<?php

declare(strict_types=1);

namespace App\Filament\Resources\Settings\Pages;

use App\Filament\Resources\Settings\SettingResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Crypt;

class EditSetting extends EditRecord
{
    protected static string $resource = SettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! empty($data['is_encrypted']) && isset($data['value']) && is_string($data['value']) && $data['value'] !== '') {
            try {
                $data['value'] = Crypt::decryptString($data['value']);
            } catch (\Throwable) {
                $data['value'] = '';
            }
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! empty($data['is_encrypted']) && isset($data['value']) && is_string($data['value']) && $data['value'] !== '') {
            $data['value'] = Crypt::encryptString($data['value']);
        }

        return $data;
    }
}
