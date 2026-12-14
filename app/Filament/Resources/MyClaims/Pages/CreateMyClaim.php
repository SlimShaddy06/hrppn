<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyClaims\Pages;

use App\Filament\Resources\MyClaims\MyClaimResource;
use App\Models\Claim;
use App\Services\Claim\ClaimService;
use App\Support\MoneyHelper;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class CreateMyClaim extends CreateRecord
{
    protected static string $resource = MyClaimResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $employment = MyClaimResource::resolveActiveEmployment();
        if ($employment === null) {
            Notification::make()->title(__('hrppn.my_profile.no_linked_employee'))->danger()->send();
            $this->halt();

            return new Claim;
        }

        try {
            $rawItems = is_array($data['items'] ?? null) ? $data['items'] : [];
            $items = [];
            foreach ($rawItems as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $items[] = [
                    'claim_type_id' => (int) ($entry['claim_type_id'] ?? 0),
                    'expense_date' => (string) ($entry['expense_date'] ?? now()->toDateString()),
                    'description' => (string) ($entry['description'] ?? ''),
                    'distance_km' => isset($entry['distance_km']) && $entry['distance_km'] !== '' ? (float) $entry['distance_km'] : null,
                    'amount_sen' => isset($entry['amount_rm']) && $entry['amount_rm'] !== '' ? MoneyHelper::toCents($entry['amount_rm']) : null,
                    'receipt_path' => isset($entry['receipt_path']) && is_string($entry['receipt_path']) ? $entry['receipt_path'] : null,
                ];
            }

            return app(ClaimService::class)->submit(
                employment: $employment,
                title: (string) $data['title'],
                month: (int) $data['claim_month'],
                year: (int) $data['claim_year'],
                items: $items,
                payWithPayroll: (bool) ($data['pay_with_payroll'] ?? true),
            );
        } catch (LogicException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $this->halt();

            return new Claim;
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
