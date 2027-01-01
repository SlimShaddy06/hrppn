<?php

declare(strict_types=1);

namespace App\Filament\Resources\PayrollRuns\Pages;

use App\Enums\PayrollStatus;
use App\Filament\Pages\PayrollReviewGrid;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\PayrollRun;
use App\Services\Payroll\PayrollRunnerService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreatePayrollRun extends CreateRecord
{
    protected static string $resource = PayrollRunResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = PayrollStatus::Draft->value;

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->record instanceof PayrollRun) {
            app(PayrollRunnerService::class)->compute($this->record, Auth::id() ? (int) Auth::id() : null);
        }
    }

    protected function getRedirectUrl(): string
    {
        return PayrollReviewGrid::getUrl(['run' => $this->record->getKey()]);
    }
}
