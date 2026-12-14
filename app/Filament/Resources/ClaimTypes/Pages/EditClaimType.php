<?php

declare(strict_types=1);

namespace App\Filament\Resources\ClaimTypes\Pages;

use App\Filament\Resources\ClaimTypes\ClaimTypeResource;
use App\Support\MoneyHelper;
use Filament\Resources\Pages\EditRecord;

class EditClaimType extends EditRecord
{
    protected static string $resource = ClaimTypeResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['annual_limit_rm'] = MoneyHelper::toRinggitString((int) ($data['annual_limit_sen'] ?? 0));

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['annual_limit_sen'] = MoneyHelper::toCents($data['annual_limit_rm'] ?? 0);
        unset($data['annual_limit_rm']);

        return $data;
    }
}
