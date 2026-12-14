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
        if (blank($this->logo_path)) {
            return null;
        }

        return Storage::disk('public')->url($this->logo_path);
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
