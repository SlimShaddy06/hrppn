<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SystemRole;
use App\Support\HrppnCache;
use App\Support\MalaysianIcParser;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasDefaultTenant;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $ic_no
 * @property string|null $ic_no_hash
 * @property string $locale
 * @property bool $is_active
 * @property string|null $app_authentication_secret
 * @property array<int, string>|null $app_authentication_recovery_codes
 * @property Carbon|null $last_login_at
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $password_changed_at
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasDefaultTenant, HasLocalePreference, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasFactory,
        HasRoles,
        InteractsWithAppAuthentication,
        InteractsWithAppAuthenticationRecovery,
        LogsActivity,
        Notifiable,
        SoftDeletes;

    /**
     * @var list<string>|null
     */
    protected ?array $cachedBranchRoleNames = null;

    /**
     * @var array<int, list<string>>|null
     */
    protected ?array $cachedBranchRolesMap = null;

    protected ?bool $cachedHasLinkedEmployee = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'ic_no',
        'ic_no_hash',
        'password',
        'locale',
        'is_active',
        'last_login_at',
        'last_activity_at',
        'password_changed_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'ic_no',
        'ic_no_hash',
        'app_authentication_secret',
        'app_authentication_recovery_codes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'ic_no' => 'encrypted',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'password_changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            if (filled($user->ic_no)) {
                $normalized = MalaysianIcParser::normalize($user->ic_no);
                $user->ic_no = $normalized !== '' ? MalaysianIcParser::format($normalized) : null;
                $user->ic_no_hash = $normalized !== '' ? MalaysianIcParser::hash($normalized) : null;
            } else {
                $user->ic_no_hash = null;
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'locale', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function preferredLocale(): string
    {
        return $this->locale ?: 'ms';
    }

    /**
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)
            ->withPivot(['is_default'])
            ->withTimestamps();
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * @return Collection<int, Branch>
     */
    public function getTenants(Panel $panel): Collection
    {
        $columns = [
            'branches.id',
            'branches.type',
            'branches.code',
            'branches.name',
            'branches.logo_path',
            'branches.district',
            'branches.state_code',
            'branches.weekend_days',
            'branches.is_active',
        ];

        if ($this->isStateWideUser()) {
            return Branch::query()
                ->select($columns)
                ->where('is_active', true)
                ->orderBy('code')
                ->get();
        }

        return $this->branches()
            ->select($columns)
            ->where('branches.is_active', true)
            ->orderBy('branches.code')
            ->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        if (! $tenant instanceof Branch || ! $tenant->is_active) {
            return false;
        }

        if ($this->isStateWideUser()) {
            return true;
        }

        return $this->branches()
            ->whereKey($tenant->getKey())
            ->exists();
    }

    public function hasLinkedEmployee(): bool
    {
        if ($this->cachedHasLinkedEmployee !== null) {
            return $this->cachedHasLinkedEmployee;
        }

        $userId = (int) $this->getKey();
        if ($userId <= 0) {
            return $this->cachedHasLinkedEmployee = false;
        }

        $cacheKey = sprintf('hrppn:user:%d:has_employee:v%d', $userId, HrppnCache::userVersion($userId));

        return $this->cachedHasLinkedEmployee = (bool) Cache::remember(
            $cacheKey,
            HrppnCache::REFERENCE_TTL_SECONDS,
            static fn (): bool => Employee::query()
                ->withoutGlobalScope('branch')
                ->where('user_id', $userId)
                ->exists(),
        );
    }

    public function getDefaultTenant(Panel $panel): ?Model
    {
        /** @var Branch|null $defaultBranch */
        $defaultBranch = $this->branches()
            ->where('branches.is_active', true)
            ->wherePivot('is_default', true)
            ->first();

        if ($defaultBranch !== null) {
            return $defaultBranch;
        }

        return $this->getTenants($panel)->first();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasAnyBranchRole([SystemRole::SuperAdmin->value]);
    }

    public static function isCurrentSuperAdmin(): bool
    {
        $user = Auth::user();

        return $user instanceof self && $user->isSuperAdmin();
    }

    public static function isCurrentBranchOrPpnAdmin(): bool
    {
        $user = Auth::user();

        return $user instanceof self
            && ! $user->isSuperAdmin()
            && $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]);
    }

    public function canSwitchAccountViewMode(): bool
    {
        $isAdmin = $this->hasAnyBranchRole([
            SystemRole::SuperAdmin->value,
            SystemRole::HrPpn->value,
            SystemRole::BranchAdmin->value,
        ]);

        return $isAdmin && $this->hasLinkedEmployee();
    }

    public function isInPersonalViewMode(): bool
    {
        if (! $this->canSwitchAccountViewMode()) {
            return false;
        }

        return request()->hasSession()
            && request()->session()->get('hrppn_view_mode') === 'ess';
    }

    public function isInAdminViewMode(): bool
    {
        $isAdmin = $this->hasAnyBranchRole([
            SystemRole::SuperAdmin->value,
            SystemRole::HrPpn->value,
            SystemRole::BranchAdmin->value,
        ]);

        return $isAdmin && ! $this->isInPersonalViewMode();
    }

    public static function personalNavigationGroup(string $defaultGroupKey): string
    {
        $user = Auth::user();
        if ($user instanceof self && $user->isInPersonalViewMode()) {
            return __($defaultGroupKey);
        }

        return static::isCurrentBranchOrPpnAdmin()
            ? __('hrppn.nav.groups.personal')
            : __($defaultGroupKey);
    }

    public static function personalNavigationSort(int $defaultSort, int $adminPersonalSort): int
    {
        $user = Auth::user();
        if ($user instanceof self && $user->isInPersonalViewMode()) {
            return $defaultSort;
        }

        return static::isCurrentBranchOrPpnAdmin() ? $adminPersonalSort : $defaultSort;
    }

    public function isStateWideUser(): bool
    {
        return $this->isSuperAdmin();
    }

    public function requiresTwoFactorAuthentication(): bool
    {
        if (! config('hrppn.security.enable_2fa', false) || ! config('hrppn.security.enforce_2fa', false)) {
            return false;
        }

        /** @var array<int, string> $mandatoryRoles */
        $mandatoryRoles = config('hrppn.security.mandatory_2fa_roles', []);

        return $this->hasAnyBranchRole($mandatoryRoles);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->getAppAuthenticationSecret());
    }

    /**
     * @param  string  $relation
     */
    public function unsetRelation($relation): static
    {
        if ($relation === 'roles') {
            $this->cachedBranchRoleNames = null;
            $this->cachedBranchRolesMap = null;
        }

        return parent::unsetRelation($relation);
    }

    /**
     * @return array<int, list<string>>
     */
    protected function loadBranchRolesMap(): array
    {
        if ($this->cachedBranchRolesMap !== null) {
            return $this->cachedBranchRolesMap;
        }

        $tableNames = config('permission.table_names');
        $teamKey = config('permission.column_names.team_foreign_key', 'branch_id');

        $rows = DB::table($tableNames['model_has_roles'])
            ->join($tableNames['roles'], $tableNames['roles'].'.id', '=', $tableNames['model_has_roles'].'.role_id')
            ->where($tableNames['model_has_roles'].'.model_type', $this->getMorphClass())
            ->where($tableNames['model_has_roles'].'.model_id', $this->getKey())
            ->get([
                $tableNames['model_has_roles'].'.'.$teamKey.' as branch_id',
                $tableNames['roles'].'.name as role_name',
            ]);

        $map = [];
        $allNames = [];

        foreach ($rows as $row) {
            $branchId = (int) ($row->branch_id ?? 0);
            $roleName = (string) $row->role_name;
            $map[$branchId] ??= [];
            if (! in_array($roleName, $map[$branchId], true)) {
                $map[$branchId][] = $roleName;
            }
            if (! in_array($roleName, $allNames, true)) {
                $allNames[] = $roleName;
            }
        }

        $this->cachedBranchRoleNames = $allNames;

        return $this->cachedBranchRolesMap = $map;
    }

    public function hasDirectRoleInBranch(int $branchId): bool
    {
        $map = $this->loadBranchRolesMap();

        return isset($map[$branchId]) && $map[$branchId] !== [];
    }

    /**
     * Check if the user holds any of the given role names across any branch/team.
     *
     * @param  array<int, string>  $roleNames
     */
    public function hasAnyBranchRole(array $roleNames): bool
    {
        if ($this->cachedBranchRoleNames === null) {
            $this->loadBranchRolesMap();
        }

        return array_intersect($this->cachedBranchRoleNames ?? [], $roleNames) !== [];
    }
}
