<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\SystemRole;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OnlineUsers extends Page
{
    protected string $view = 'filament.pages.online-users';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    protected static ?int $navigationSort = 35;

    public int $windowMinutes = 15;

    public static function getNavigationLabel(): string
    {
        return __('hrppn.online_users.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.online_users.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('hrppn.online_users.subheading');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.system');
    }

    public static function canAccess(): bool
    {
        return User::isCurrentSuperAdmin();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function refreshList(): void
    {
        // Trigger Livewire re-render
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $windowMinutes = in_array($this->windowMinutes, [5, 15, 30, 60], true)
            ? $this->windowMinutes
            : 15;

        $now = Carbon::now();
        $cutoff = $now->copy()->subMinutes($windowMinutes);
        $cutoffTimestamp = $cutoff->timestamp;

        $sessionsByUser = $this->loadActiveDatabaseSessions($cutoffTimestamp);
        $sessionUserIds = array_keys($sessionsByUser);

        /** @var Collection<int, User> $onlineUsers */
        $onlineUsers = User::query()
            ->withoutGlobalScopes()
            ->with(['branches:id,code,name'])
            ->where('is_active', true)
            ->where(function ($query) use ($cutoff, $sessionUserIds): void {
                $query->where('last_activity_at', '>=', $cutoff);

                if ($sessionUserIds !== []) {
                    $query->orWhereIn('id', $sessionUserIds);
                }
            })
            ->orderByDesc('last_activity_at')
            ->get();

        $userIds = $onlineUsers->pluck('id')->all();
        $rolesByUser = $this->loadRoleLabelsByUser($userIds);
        $latestAuthLoginByUser = $this->loadLatestLoginMetadataByUser($userIds);

        $currentUserId = Auth::id();
        $dateFormat = (string) config('hrppn.formatting.datetime', 'd/m/Y H:i');

        $rows = $onlineUsers
            ->map(function (User $user) use ($sessionsByUser, $rolesByUser, $latestAuthLoginByUser, $currentUserId, $now, $dateFormat): array {
                $sessionInfo = $sessionsByUser[$user->getKey()] ?? null;
                $loginMeta = $latestAuthLoginByUser[$user->getKey()] ?? null;

                $lastActivityAt = $user->last_activity_at;
                if ($sessionInfo !== null) {
                    $sessionTime = Carbon::createFromTimestamp($sessionInfo['last_activity']);
                    if ($lastActivityAt === null || $sessionTime->greaterThan($lastActivityAt)) {
                        $lastActivityAt = $sessionTime;
                    }
                }

                $ipAddress = $sessionInfo['ip_address'] ?? ($loginMeta['ip'] ?? '-');
                $userAgentRaw = $sessionInfo['user_agent'] ?? ($loginMeta['user_agent'] ?? null);
                $isVeryRecent = $lastActivityAt !== null && $lastActivityAt->diffInMinutes($now) < 5;

                return [
                    'id' => $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_current_user' => $currentUserId === $user->getKey(),
                    'branches' => $user->branches->map(fn (Branch $b): string => $b->code)->values()->all(),
                    'roles' => $rolesByUser[$user->getKey()] ?? [],
                    'ip_address' => $ipAddress,
                    'device' => $this->formatUserAgent($userAgentRaw),
                    'sessions_count' => $sessionInfo['count'] ?? 1,
                    'is_very_recent' => $isVeryRecent,
                    'last_login_formatted' => $user->last_login_at?->timezone('Asia/Kuala_Lumpur')->format($dateFormat) ?? '-',
                    'last_activity_at' => $lastActivityAt,
                    'last_activity_formatted' => $lastActivityAt?->timezone('Asia/Kuala_Lumpur')->format($dateFormat) ?? '-',
                    'last_activity_human' => $lastActivityAt?->locale(app()->getLocale())->diffForHumans() ?? '-',
                ];
            })
            ->sortByDesc(fn (array $row): int => $row['last_activity_at'] instanceof Carbon ? $row['last_activity_at']->timestamp : 0)
            ->values()
            ->all();

        $activeNowCount = collect($rows)
            ->filter(fn (array $row): bool => $row['last_activity_at'] !== null && $row['last_activity_at']->diffInMinutes($now) < 2)
            ->count();

        $todayStart = CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfDay()->utc();
        $todayLoginsCount = Activity::query()
            ->withoutGlobalScope('branch')
            ->where('log_name', 'auth')
            ->where('description', 'user_logged_in')
            ->where('created_at', '>=', $todayStart)
            ->distinct('causer_id')
            ->count('causer_id');

        $recentAuthLogs = Activity::query()
            ->withoutGlobalScope('branch')
            ->with(['causer:id,name,email'])
            ->where('log_name', 'auth')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(function (Activity $activity) use ($dateFormat): array {
                /** @var User|null $causer */
                $causer = $activity->causer instanceof User ? $activity->causer : null;
                $props = $activity->properties?->toArray() ?? [];

                return [
                    'id' => $activity->getKey(),
                    'event' => (string) $activity->description,
                    'user_name' => $causer instanceof User ? $causer->name : (is_string($props['email'] ?? null) ? $props['email'] : '-'),
                    'user_email' => $causer instanceof User ? $causer->email : (is_string($props['email'] ?? null) ? $props['email'] : ''),
                    'ip' => is_string($props['ip'] ?? null) ? $props['ip'] : '-',
                    'device' => $this->formatUserAgent(is_string($props['user_agent'] ?? null) ? $props['user_agent'] : null),
                    'created_at_formatted' => $activity->created_at?->timezone('Asia/Kuala_Lumpur')->format($dateFormat) ?? '-',
                    'created_at_human' => $activity->created_at?->locale(app()->getLocale())->diffForHumans() ?? '-',
                ];
            })
            ->all();

        return [
            'rows' => $rows,
            'onlineCount' => count($rows),
            'activeNowCount' => $activeNowCount,
            'todayLoginsCount' => $todayLoginsCount,
            'recentAuthLogs' => $recentAuthLogs,
            'windowMinutes' => $windowMinutes,
        ];
    }

    /**
     * @return array<int, array{ip_address: ?string, user_agent: ?string, last_activity: int, count: int}>
     */
    private function loadActiveDatabaseSessions(int $cutoffTimestamp): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        $table = (string) config('session.table', 'sessions');
        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->whereNotNull('user_id')
            ->where('last_activity', '>=', $cutoffTimestamp)
            ->orderByDesc('last_activity')
            ->get(['user_id', 'ip_address', 'user_agent', 'last_activity']);

        $grouped = [];
        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            if (! isset($grouped[$userId])) {
                $grouped[$userId] = [
                    'ip_address' => is_string($row->ip_address) ? $row->ip_address : null,
                    'user_agent' => is_string($row->user_agent) ? $row->user_agent : null,
                    'last_activity' => (int) $row->last_activity,
                    'count' => 1,
                ];
            } else {
                $grouped[$userId]['count']++;
            }
        }

        return $grouped;
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, list<string>>
     */
    private function loadRoleLabelsByUser(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $tableNames = config('permission.table_names');
        $rows = DB::table($tableNames['model_has_roles'])
            ->join($tableNames['roles'], $tableNames['roles'].'.id', '=', $tableNames['model_has_roles'].'.role_id')
            ->where($tableNames['model_has_roles'].'.model_type', (new User)->getMorphClass())
            ->whereIn($tableNames['model_has_roles'].'.model_id', $userIds)
            ->select([
                $tableNames['model_has_roles'].'.model_id as user_id',
                $tableNames['roles'].'.name as role_name',
            ])
            ->distinct()
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $uid = (int) $row->user_id;
            $roleName = (string) $row->role_name;
            $label = SystemRole::tryFrom($roleName)?->getLabel() ?? $roleName;
            $result[$uid] ??= [];
            if (! in_array($label, $result[$uid], true)) {
                $result[$uid][] = $label;
            }
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, array{ip: ?string, user_agent: ?string}>
     */
    private function loadLatestLoginMetadataByUser(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $logs = Activity::query()
            ->withoutGlobalScope('branch')
            ->where('log_name', 'auth')
            ->where('description', 'user_logged_in')
            ->where('causer_type', (new User)->getMorphClass())
            ->whereIn('causer_id', $userIds)
            ->orderByDesc('id')
            ->limit(max(20, count($userIds) * 3))
            ->get(['causer_id', 'properties']);

        $result = [];
        foreach ($logs as $log) {
            $uid = (int) $log->causer_id;
            if (isset($result[$uid])) {
                continue;
            }

            $props = $log->properties?->toArray() ?? [];
            $result[$uid] = [
                'ip' => is_string($props['ip'] ?? null) ? $props['ip'] : null,
                'user_agent' => is_string($props['user_agent'] ?? null) ? $props['user_agent'] : null,
            ];
        }

        return $result;
    }

    private function formatUserAgent(?string $userAgent): string
    {
        if (! is_string($userAgent) || trim($userAgent) === '') {
            return '-';
        }

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') || str_contains($userAgent, 'Opera') => 'Opera',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Browser',
        };

        $os = match (true) {
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Mac OS X') || str_contains($userAgent, 'Macintosh') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        return "{$browser} • {$os}";
    }
}
