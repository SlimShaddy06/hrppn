<?php

declare(strict_types=1);

namespace App\Filament\Resources\Settings\Pages;

use App\Filament\Resources\Settings\SettingResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Crypt;

class CreateSetting extends CreateRecord
{
    protected static string $resource = SettingResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! empty($data['is_encrypted']) && isset($data['value']) && is_string($data['value']) && $data['value'] !== '') {
            $data['value'] = Crypt::encryptString($data['value']);
        }

        return $data;
    }
}
