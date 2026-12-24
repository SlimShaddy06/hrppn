<?php

declare(strict_types=1);

namespace App\Imports;

use App\Enums\PayrollLineType;
use App\Models\Employment;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\PayrollRunOverride;
use App\Support\BranchContext;
use App\Support\MoneyHelper;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Throwable;

class PayrollAdjustmentsImport implements ToCollection, WithHeadingRow
{
    public int $importedAdjustments = 0;

    public int $importedOverrides = 0;

    /**
     * @var array<int, array{row: int, message: string}>
     */
    public array $rowErrors = [];

    public function __construct(
        protected PayrollRun $payrollRun,
    ) {}

    /**
     * @param  Collection<int, Collection<string, mixed>>  $rows
     */
    public function collection(Collection $rows): void
    {
        app(BranchContext::class)->withoutTenancy(function () use ($rows): void {
            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;

                try {
                    $this->processRow($row, $rowNumber);
                } catch (Throwable $e) {
                    $this->rowErrors[] = [
                        'row' => $rowNumber,
                        'message' => $e->getMessage(),
                    ];
                }
            }
        });
    }

    /**
     * @param  Collection<string, mixed>  $row
     */
    protected function processRow(Collection $row, int $rowNumber): void
    {
        $staffNo = trim((string) ($row['staff_no'] ?? ''));
        if ($staffNo === '') {
            return; // skip blank lines quietly
        }

        /** @var Employment|null $employment */
        $employment = Employment::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $this->payrollRun->branch_id)
            ->where('staff_no', $staffNo)
            ->first();

        if ($employment === null) {
            throw new \InvalidArgumentException("Baris {$rowNumber}: No. staf '{$staffNo}' tidak ditemui di cawangan ini.");
        }

        $actionType = strtolower(trim((string) ($row['action_type'] ?? 'earning')));
        $amountRaw = $row['amount_rm'] ?? 0;
        $amountSen = MoneyHelper::toCents(is_string($amountRaw) || is_int($amountRaw) || is_float($amountRaw) ? $amountRaw : 0);
        $notes = trim((string) ($row['notes'] ?? '')) ?: null;

        if ($actionType === 'exclude') {
            PayrollRunOverride::query()
                ->withoutGlobalScope('branch')
                ->updateOrCreate(
                    [
                        'payroll_run_id' => $this->payrollRun->getKey(),
                        'employment_id' => $employment->getKey(),
                    ],
                    [
                        'branch_id' => $this->payrollRun->branch_id,
                        'is_excluded' => true,
                        'notes' => $notes,
                    ],
                );
            $this->importedOverrides++;

            return;
        }

        if ($actionType === 'basic_override') {
            if ($amountSen <= 0) {
                throw new \InvalidArgumentException("Baris {$rowNumber}: Amaun gaji pokok mesti lebih daripada 0.");
            }

            PayrollRunOverride::query()
                ->withoutGlobalScope('branch')
                ->updateOrCreate(
                    [
                        'payroll_run_id' => $this->payrollRun->getKey(),
                        'employment_id' => $employment->getKey(),
                    ],
                    [
                        'branch_id' => $this->payrollRun->branch_id,
                        'is_excluded' => false,
                        'override_basic_salary_sen' => $amountSen,
                        'notes' => $notes,
                    ],
                );
            $this->importedOverrides++;

            return;
        }

        if ($actionType === 'unpaid_leave_days') {
            $days = is_numeric($amountRaw) ? max(0.0, (float) $amountRaw) : 0.0;

            PayrollRunOverride::query()
                ->withoutGlobalScope('branch')
                ->updateOrCreate(
                    [
                        'payroll_run_id' => $this->payrollRun->getKey(),
                        'employment_id' => $employment->getKey(),
                    ],
                    [
                        'branch_id' => $this->payrollRun->branch_id,
                        'override_unpaid_leave_days' => $days,
                        'notes' => $notes,
                    ],
                );
            $this->importedOverrides++;

            return;
        }

        if (! in_array($actionType, ['earning', 'deduction'], true)) {
            throw new \InvalidArgumentException("Baris {$rowNumber}: Jenis tindakan '{$actionType}' tidak sah (guna earning/deduction/basic_override/unpaid_leave_days/exclude).");
        }

        if ($amountSen <= 0) {
            throw new \InvalidArgumentException("Baris {$rowNumber}: Amaun mesti lebih daripada RM 0.00.");
        }

        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        if ($code === '') {
            $code = $actionType === 'earning' ? 'ADJ_EARN' : 'ADJ_DED';
        }

        $labelMs = trim((string) ($row['label_ms'] ?? '')) ?: $code;
        $labelEn = trim((string) ($row['label_en'] ?? '')) ?: $labelMs;

        $isEarning = $actionType === 'earning';

        PayrollAdjustment::query()
            ->withoutGlobalScope('branch')
            ->create([
                'branch_id' => $this->payrollRun->branch_id,
                'payroll_run_id' => $this->payrollRun->getKey(),
                'employment_id' => $employment->getKey(),
                'type' => $isEarning ? PayrollLineType::Earning : PayrollLineType::Deduction,
                'code' => substr($code, 0, 30),
                'label_ms' => $labelMs,
                'label_en' => $labelEn,
                'amount_sen' => $amountSen,
                'is_epf_applicable' => $isEarning ? $this->toBool($row['epf'] ?? true) : false,
                'is_socso_applicable' => $isEarning ? $this->toBool($row['socso'] ?? true) : false,
                'is_eis_applicable' => $isEarning ? $this->toBool($row['eis'] ?? true) : false,
                'is_pcb_applicable' => $isEarning ? $this->toBool($row['pcb'] ?? true) : false,
                'notes' => $notes,
            ]);

        $this->importedAdjustments++;
    }

    protected function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $str = strtolower(trim((string) $value));

        return ! in_array($str, ['0', 'false', 'no', 'tidak', 't', 'n'], true);
    }
}
