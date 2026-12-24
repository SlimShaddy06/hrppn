<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BranchType;
use App\Enums\TerengganuDistrict;
use App\Models\Concerns\HasAuditColumns;
use Database\Factories\BranchFactory;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasCurrentTenantLabel;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property BranchType $type
 * @property string $code
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $logo_path
 * @property string|null $logo_data
 * @property string|null $epf_employer_no
 * @property string|null $socso_employer_no
 * @property string|null $lhdn_employer_no
 * @property string|null $hrdf_no
 * @property TerengganuDistrict|null $district
 * @property string $state_code
 * @property array<int, string> $weekend_days
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int $geofence_radius_meters
 * @property bool $is_active
 */
class Branch extends Model implements HasAvatar, HasCurrentTenantLabel, HasName
{
    /** @use HasFactory<BranchFactory> */
    use HasAuditColumns, HasFactory, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'code',
        'name',
        'address',
        'phone',
        'email',
        'logo_path',
        'epf_employer_no',
        'socso_employer_no',
        'lhdn_employer_no',
        'hrdf_no',
        'district',
        'state_code',
        'weekend_days',
        'latitude',
        'longitude',
        'geofence_radius_meters',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'logo_data',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BranchType::class,
            'district' => TerengganuDistrict::class,
            'weekend_days' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'geofence_radius_meters' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $branch): void {
            if ($branch->isDirty('logo_path')) {
                $logoPath = $branch->logo_path;

                if (blank($logoPath)) {
                    $branch->logo_data = null;
                } elseif (Storage::disk('public')->exists((string) $logoPath)) {
                    $bytes = Storage::disk('public')->get((string) $logoPath);

                    if (is_string($bytes) && $bytes !== '' && strlen($bytes) <= 524288) {
                        $branch->logo_data = base64_encode($bytes);
                    }
                }
            }
        });
    }

    public function ensureLogoExistsOnDisk(): void
    {
        if (blank($this->logo_path)) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists((string) $this->logo_path)) {
            return;
        }

        $logoData = array_key_exists('logo_data', $this->attributes)
            ? $this->logo_data
            : self::query()->whereKey($this->getKey())->value('logo_data');

        if (blank($logoData)) {
            return;
        }

        $bytes = base64_decode((string) $logoData, true);
        if (is_string($bytes) && $bytes !== '') {
            $disk->put((string) $this->logo_path, $bytes, 'public');
        }
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function getFilamentName(): string
    {
        return "{$this->code} — {$this->name}";
    }

    public function getCurrentTenantLabel(): string
    {
        return __('hrppn.tenancy.active_branch');
    }

    public function getFilamentAvatarUrl(): ?string
    {
        if (filled($this->logo_path)) {
            $this->ensureLogoExistsOnDisk();

            $disk = Storage::disk('public');
            if ($disk->exists((string) $this->logo_path)) {
                return $disk->url((string) $this->logo_path);
            }

            if (filled($this->logo_data)) {
                return 'data:image/png;base64,'.$this->logo_data;
            }
        }

        return $this->defaultAvatarDataUri();
    }

    public function defaultAvatarDataUri(): string
    {
        $monogram = $this->resolveAvatarMonogram();
        $isPpn = $this->type === BranchType::PPN;
        $startColor = $isPpn ? '#0b6e4f' : '#0665d0';
        $endColor = $isPpn ? '#0665d0' : '#044c9c';
        $fontSize = strlen($monogram) >= 3 ? '21' : '25';
        $safeText = htmlspecialchars($monogram, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">
  <defs>
    <linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="{$startColor}"/>
      <stop offset="100%" stop-color="{$endColor}"/>
    </linearGradient>
  </defs>
  <rect width="64" height="64" rx="14" fill="url(#g)"/>
  <text x="50%" y="52%" fill="#ffffff" font-family="Inter, system-ui, -apple-system, sans-serif" font-size="{$fontSize}" font-weight="700" letter-spacing="0.5" text-anchor="middle" dominant-baseline="central">{$safeText}</text>
</svg>
SVG;

        return 'data:image/svg+xml;utf8,'.rawurlencode($svg);
    }

    private function resolveAvatarMonogram(): string
    {
        if ($this->type === BranchType::PPN) {
            return 'PPN';
        }

        $cleanName = trim((string) preg_replace('/\([^)]*\)/', '', (string) $this->name));
        $cleanName = trim((string) preg_replace('/^PPK\b/i', '', $cleanName));
        $words = preg_split('/\s+/', $cleanName) ?: [];
        $words = array_values(array_filter(
            $words,
            static fn (string $word): bool => preg_replace('/[^A-Za-z0-9]/', '', $word) !== '',
        ));

        if (count($words) >= 2) {
            $first = preg_replace('/[^A-Za-z0-9]/', '', $words[0]) ?? '';
            $second = preg_replace('/[^A-Za-z0-9]/', '', $words[1]) ?? '';

            return strtoupper(substr($first, 0, 1).substr($second, 0, 1));
        }

        if (count($words) === 1) {
            $single = preg_replace('/[^A-Za-z0-9]/', '', $words[0]) ?? '';
            if (strlen($single) >= 2) {
                return strtoupper(substr($single, 0, 2));
            }
        }

        $code = strtoupper((string) preg_replace('/^PPK/i', '', (string) $this->code));
        $code = preg_replace('/[^A-Z0-9]/', '', $code) ?? '';

        return $code !== '' ? substr($code, 0, 3) : 'PPK';
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['is_default'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<Setting, $this>
     */
    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class);
    }

    /**
     * @return HasMany<Role, $this>
     */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class, 'branch_id');
    }

    public function isParentOrganization(): bool
    {
        return $this->type === BranchType::PPN;
    }
}
