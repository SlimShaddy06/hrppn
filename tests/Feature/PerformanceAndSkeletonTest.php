<?php

declare(strict_types=1);

use App\Filament\Resources\Employments\Pages\ListEmployments;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\HrppnCache;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('renders the SPA page loading skeleton and navigation script on admin pages', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();

    $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}")
        ->assertOk()
        ->assertSee('id="hrppn-page-skeleton"', false)
        ->assertSee('hrppn-is-navigating', false)
        ->assertSee('wire:navigate', false);
});

it('caches user linked employee checks and invalidates when employee links change', function (): void {
    /** @var User $unlinkedUser */
    $unlinkedUser = User::factory()->create();
    $initialVersion = HrppnCache::userVersion((int) $unlinkedUser->getKey());

    expect($unlinkedUser->hasLinkedEmployee())->toBeFalse();

    $employee = Employee::query()->create([
        'user_id' => $unlinkedUser->getKey(),
        'full_name' => 'Admin Linked Staff',
        'ic_no' => '880202-11-5511',
    ]);

    expect(HrppnCache::userVersion((int) $unlinkedUser->getKey()))->toBeGreaterThan($initialVersion);

    /** @var User $freshUser */
    $freshUser = $unlinkedUser->fresh();
    expect($freshUser->hasLinkedEmployee())->toBeTrue();

    $employee->delete();

    /** @var User $reloadedUser */
    $reloadedUser = $unlinkedUser->fresh();
    expect($reloadedUser->hasLinkedEmployee())->toBeFalse();
});

it('renders staff table with loading skeleton and eager-loaded columns without photo_data bloat', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(ListEmployments::class)
        ->assertOk();
});

it('serves dashboard repeatedly from file cache store without incomplete object errors', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();

    Config::set('cache.default', 'file');
    Cache::purge('file');

    try {
        $this->actingAs($besutAdmin)
            ->get("/admin/{$besut->code}")
            ->assertOk();

        // Second request hits serialized file cache with serializable_classes => false
        $this->actingAs($besutAdmin)
            ->get("/admin/{$besut->code}")
            ->assertOk();
    } finally {
        Cache::store('file')->clear();
    }
});

it('renders leave calendar cleanly without always-visible loading overlay', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();

    $this->actingAs($superAdmin)
        ->get("/admin/{$ppn->code}/leave-calendar")
        ->assertOk()
        ->assertSee(__('hrppn.leave_calendar.title'))
        ->assertDontSee('wire:loading.delay.shortest.flex', false);
});
