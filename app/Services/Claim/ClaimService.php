<?php

declare(strict_types=1);

namespace App\Services\Claim;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\ClaimItem;
use App\Models\ClaimType;
use App\Models\Employment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

class ClaimService
{
    public function calculateMileageSen(ClaimType $type, float $km): int
    {
        if ($km <= 0) {
            return 0;
        }

        $tiers = $type->mileage_tiers;
        if (! is_array($tiers) || $tiers === []) {
            return (int) round($km * 85); // Default RM 0.85/km
        }

        $remainingKm = $km;
        $previousCap = 0.0;
        $totalSen = 0.0;

        foreach ($tiers as $tier) {
            if ($remainingKm <= 0) {
                break;
            }

            $upTo = isset($tier['up_to_km']) ? (float) $tier['up_to_km'] : null;
            $rateSen = (int) $tier['rate_sen'];

            if ($upTo === null) {
                $totalSen += $remainingKm * $rateSen;
                $remainingKm = 0;

                break;
            }

            $sliceCapacity = max(0.0, $upTo - $previousCap);
            $sliceKm = min($remainingKm, $sliceCapacity);
            $totalSen += $sliceKm * $rateSen;
            $remainingKm -= $sliceKm;
            $previousCap = $upTo;
        }

        return (int) round($totalSen);
    }

    /**
     * @param  list<array{
     *     claim_type_id: int,
     *     expense_date: string,
     *     description: string,
     *     distance_km?: float|null,
     *     amount_sen?: int|null,
     *     receipt_path?: string|null
     * }>  $items
     */
    public function submit(
        Employment $employment,
        string $title,
        int $month,
        int $year,
        array $items,
        bool $payWithPayroll = true,
    ): Claim {
        if ($items === []) {
            throw new LogicException(__('hrppn.errors.claim_empty_items'));
        }

        $employment->loadMissing(['branch', 'employee']);

        return DB::transaction(function () use ($employment, $title, $month, $year, $items, $payWithPayroll): Claim {
            $resolvedItems = [];
            $totalSen = 0;
            $perTypeRequested = [];

            foreach ($items as $entry) {
                /** @var ClaimType $type */
                $type = ClaimType::query()
                    ->withoutGlobalScope('branch')
                    ->where('branch_id', $employment->branch_id)
                    ->findOrFail((int) $entry['claim_type_id']);

                $receiptPath = isset($entry['receipt_path']) && $entry['receipt_path'] !== ''
                    ? $entry['receipt_path']
                    : null;

                if ($type->requires_receipt && $receiptPath === null) {
                    throw new LogicException(__('hrppn.errors.claim_receipt_required', ['type' => $type->localized_name]));
                }

                $distanceKm = isset($entry['distance_km']) ? (float) $entry['distance_km'] : null;
                $amountSen = $type->is_mileage && $distanceKm !== null
                    ? $this->calculateMileageSen($type, $distanceKm)
                    : (int) ($entry['amount_sen'] ?? 0);

                if ($amountSen <= 0) {
                    throw new LogicException(__('hrppn.errors.claim_invalid_amount'));
                }

                $totalSen += $amountSen;
                $perTypeRequested[$type->getKey()] = ($perTypeRequested[$type->getKey()] ?? 0) + $amountSen;

                $resolvedItems[] = [
                    'claim_type_id' => $type->getKey(),
                    'expense_date' => CarbonImmutable::parse($entry['expense_date'])->toDateString(),
                    'description' => $entry['description'],
                    'distance_km' => $distanceKm,
                    'amount_sen' => $amountSen,
                    'receipt_path' => $receiptPath,
                    'receipt_disk' => 'private',
                ];
            }

            foreach ($perTypeRequested as $typeId => $requestedSen) {
                /** @var ClaimType $type */
                $type = ClaimType::query()->withoutGlobalScope('branch')->findOrFail($typeId);
                if ($type->annual_limit_sen <= 0) {
                    continue;
                }

                $usedSen = (int) ClaimItem::query()
                    ->where('claim_type_id', $typeId)
                    ->whereHas('claim', function ($q) use ($employment, $year): void {
                        $q->withoutGlobalScope('branch')
                            ->where('employment_id', $employment->getKey())
                            ->where('claim_year', $year)
                            ->whereIn('status', [
                                ClaimStatus::Pending->value,
                                ClaimStatus::Approved->value,
                                ClaimStatus::Paid->value,
                            ]);
                    })
                    ->sum('amount_sen');

                if (($usedSen + $requestedSen) > $type->annual_limit_sen) {
                    throw new LogicException(__('hrppn.errors.claim_annual_limit_exceeded', ['type' => $type->localized_name]));
                }
            }

            $seq = Claim::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $employment->branch_id)
                ->where('claim_year', $year)
                ->count() + 1;

            $claimNo = sprintf('CLM-%s-%04d-%04d', $employment->branch->code, $year, $seq);

            /** @var Claim $claim */
            $claim = Claim::query()->create([
                'branch_id' => $employment->branch_id,
                'employment_id' => $employment->getKey(),
                'employee_id' => $employment->employee_id,
                'claim_no' => $claimNo,
                'title' => $title,
                'claim_month' => $month,
                'claim_year' => $year,
                'total_amount_sen' => $totalSen,
                'pay_with_payroll' => $payWithPayroll,
                'status' => ClaimStatus::Pending,
                'submitted_at' => now(),
            ]);

            $claim->items()->createMany($resolvedItems);

            return $claim->fresh(['items.claimType']) ?? $claim;
        });
    }

    public function approve(Claim $claim, User $reviewer, ?string $notes = null): Claim
    {
        if ($claim->status !== ClaimStatus::Pending) {
            throw new LogicException(__('hrppn.errors.claim_not_pending'));
        }

        $claim->update([
            'status' => ClaimStatus::Approved,
            'reviewed_by' => $reviewer->getKey(),
            'reviewed_at' => now(),
            'decision_notes' => $notes,
        ]);

        return $claim->refresh();
    }

    public function reject(Claim $claim, User $reviewer, string $notes): Claim
    {
        if ($claim->status !== ClaimStatus::Pending) {
            throw new LogicException(__('hrppn.errors.claim_not_pending'));
        }

        $claim->update([
            'status' => ClaimStatus::Rejected,
            'reviewed_by' => $reviewer->getKey(),
            'reviewed_at' => now(),
            'decision_notes' => $notes,
        ]);

        return $claim->refresh();
    }

    public function cancel(Claim $claim, User $actor): Claim
    {
        if ($claim->status !== ClaimStatus::Pending) {
            throw new LogicException(__('hrppn.errors.claim_not_pending'));
        }

        $claim->update([
            'status' => ClaimStatus::Cancelled,
            'updated_by' => $actor->getKey(),
        ]);

        return $claim->refresh();
    }
}
