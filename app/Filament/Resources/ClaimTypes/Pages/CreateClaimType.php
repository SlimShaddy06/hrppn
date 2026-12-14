<?php

declare(strict_types=1);

namespace App\Filament\Resources\ClaimTypes\Pages;

use App\Filament\Resources\ClaimTypes\ClaimTypeResource;
use App\Support\MoneyHelper;
use Filament\Resources\Pages\CreateRecord;

class CreateClaimType extends CreateRecord
{
    protected static string $resource = ClaimTypeResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['annual_limit_sen'] = MoneyHelper::toCents($data['annual_limit_rm'] ?? 0);
        unset($data['annual_limit_rm']);

        return $data;
    }
}
