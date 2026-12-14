<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SettingsService
{
    public function get(string $group, string $key, mixed $default = null, ?int $branchId = null): mixed
    {
        if ($branchId !== null) {
            $branchKey = self::cacheKey($branchId, $group, $key);
            $branchValue = Cache::remember($branchKey, 300, static function () use ($branchId, $group, $key): array {
                $branchSetting = Setting::query()
                    ->withoutGlobalScope('branch')
                    ->where('branch_id', $branchId)
                    ->where('group', $group)
                    ->where('key', $key)
                    ->first();

                return $branchSetting !== null
                    ? ['found' => true, 'value' => $branchSetting->getTypedValue()]
                    : ['found' => false, 'value' => null];
            });

            if ($branchValue['found']) {
                return $branchValue['value'];
            }
        }

        $globalKey = self::cacheKey(null, $group, $key);
        $globalValue = Cache::remember($globalKey, 300, static function () use ($group, $key): array {
            $globalSetting = Setting::query()
                ->withoutGlobalScope('branch')
                ->whereNull('branch_id')
                ->where('group', $group)
                ->where('key', $key)
                ->first();

            return $globalSetting !== null
                ? ['found' => true, 'value' => $globalSetting->getTypedValue()]
                : ['found' => false, 'value' => null];
        });

        if ($globalValue['found']) {
            return $globalValue['value'];
        }

        return $default;
    }

    public static function cacheKey(?int $branchId, string $group, string $key): string
    {
        return sprintf('hrppn:setting:%s:%s:%s', $branchId ?? 'global', $group, $key);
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

        $setting = Setting::query()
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

        Cache::forget(self::cacheKey($branchId, $group, $key));

        return $setting;
    }
}
