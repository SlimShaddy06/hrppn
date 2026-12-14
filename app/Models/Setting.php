<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use App\Services\SettingsService;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property string $group
 * @property string $key
 * @property string|null $value
 * @property string $type
 * @property bool $is_encrypted
 * @property string|null $description_ms
 * @property string|null $description_en
 */
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use BelongsToBranch, HasAuditColumns, HasFactory, LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'group',
        'key',
        'value',
        'type',
        'is_encrypted',
        'description_ms',
        'description_en',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $flush = static function (self $setting): void {
            Cache::forget(SettingsService::cacheKey($setting->branch_id, $setting->group, $setting->key));
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['branch_id', 'group', 'key', 'value', 'type'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function getTypedValue(): mixed
    {
        $raw = $this->value;

        if ($raw !== null && $this->is_encrypted) {
            $raw = Crypt::decryptString($raw);
        }

        if ($raw === null) {
            return null;
        }

        return match ($this->type) {
            'integer' => (int) $raw,
            'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($raw, true),
            default => $raw,
        };
    }

    public function getLocalizedDescription(): ?string
    {
        return app()->getLocale() === 'en'
            ? ($this->description_en ?? $this->description_ms)
            : ($this->description_ms ?? $this->description_en);
    }
}
