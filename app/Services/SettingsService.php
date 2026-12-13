<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;

class SettingsService
{
    public function get(string $group, string $key, mixed $default = null, ?int $branchId = null): mixed
    {
        if ($branchId !== null) {
            $branchSetting = Setting::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branchId)
                ->where('group', $group)
                ->where('key', $key)
                ->first();

            if ($branchSetting !== null) {
                return $branchSetting->getTypedValue();
            }
        }

        $globalSetting = Setting::query()
            ->withoutGlobalScope('branch')
            ->whereNull('branch_id')
            ->where('group', $group)
            ->where('key', $key)
            ->first();

        if ($globalSetting !== null) {
            return $globalSetting->getTypedValue();
        }

        return $default;
    }

    public function set(
        string $group,
        string $key,
        mixed $value,
        ?int $branchId = null,
        string $type = 'string',
        bool $isEncrypted = false,
        ?string $descriptionMs = null,
        ?string $descriptionEn = null,
    ): Setting {
        $serialized = match ($type) {
            'json' => json_encode($value, JSON_THROW_ON_ERROR),
            'boolean' => $value ? '1' : '0',
            default => $value === null ? null : (string) $value,
        };

        if ($serialized !== null && $isEncrypted) {
            $serialized = Crypt::encryptString($serialized);
        }

        return Setting::query()
            ->withoutGlobalScope('branch')
            ->updateOrCreate(
                [
                    'branch_id' => $branchId,
                    'group' => $group,
                    'key' => $key,
                ],
                [
                    'value' => $serialized,
                    'type' => $type,
                    'is_encrypted' => $isEncrypted,
                    'description_ms' => $descriptionMs,
                    'description_en' => $descriptionEn,
                ],
            );
    }
}
