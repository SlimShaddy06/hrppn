<?php

declare(strict_types=1);

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\CalendarEvents\Pages\ListCalendarEvents;
use App\Models\Branch;
use App\Models\CalendarEvent;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\UserSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RoleAndPermissionSeeder::class,
        UserSeeder::class,
        SettingSeeder::class,
    ]);
});

it('allows branch admin to create calendar events from dashboard and displays public holidays with branch isolation', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    $hrPpn->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();
    $kemamanAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfWeek()->addDay();

    PublicHoliday::query()->create([
        'branch_id' => null,
        'state_code' => 'TRG',
        'name_ms' => 'Hari Keputeraan Uji',
        'name_en' => 'Test Holiday',
        'date' => $today->toDateString(),
        'is_recurring' => false,
        'is_active' => true,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    // Besut admin creates a branch-scoped event via Dashboard modal action
    $this->actingAs($besutAdmin);
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(Dashboard::class)
        ->callAction('createCalendarEvent', data: [
            'title' => 'Mesyuarat Agihan PPK Besut',
            'event_date' => $today->toDateString(),
            'end_date' => $today->addDay()->toDateString(),
            'color' => 'cobalt',
            'description' => 'Bilik Mesyuarat Besut',
        ])
        ->assertHasNoActionErrors()
        ->assertSee('Mesyuarat Agihan PPK')
        ->assertSee('Hari Keputeraan Uji');

    /** @var CalendarEvent $besutEvent */
    $besutEvent = CalendarEvent::query()->where('title', 'Mesyuarat Agihan PPK Besut')->firstOrFail();
    expect($besutEvent->branch_id)->toBe($besut->getKey());

    // SuperAdmin creates a global event visible across all branches and can see branch events
    $this->actingAs($superAdmin);
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(Dashboard::class)
        ->callAction('createCalendarEvent', data: [
            'title' => 'Perhimpunan Bulanan PPN',
            'event_date' => $today->toDateString(),
            'color' => 'accent',
            'is_global' => true,
        ])
        ->assertHasNoActionErrors();

    /** @var CalendarEvent $globalEvent */
    $globalEvent = CalendarEvent::query()->where('title', 'Perhimpunan Bulanan PPN')->firstOrFail();
    expect($globalEvent->branch_id)->toBeNull();

    // HR PPN has same branch isolation as PPK: cannot see Besut events or edit global events
    $this->actingAs($hrPpn);
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(Dashboard::class)
        ->callAction('createCalendarEvent', data: [
            'title' => 'Mesyuarat Dalaman PPN',
            'event_date' => $today->toDateString(),
            'color' => 'cobalt',
        ])
        ->assertHasNoActionErrors()
        ->assertSee('Mesyuarat Dalaman PPN')
        ->assertSee('Perhimpunan Bulanan PPN')
        ->assertDontSee('Mesyuarat Agihan PPK');

    /** @var CalendarEvent $ppnEvent */
    $ppnEvent = CalendarEvent::query()->where('title', 'Mesyuarat Dalaman PPN')->firstOrFail();
    expect($ppnEvent->branch_id)->toBe($ppn->getKey());

    Livewire::test(ListCalendarEvents::class)
        ->assertCanSeeTableRecords([$ppnEvent, $globalEvent])
        ->assertCanNotSeeTableRecords([$besutEvent]);

    expect($hrPpn->can('update', $globalEvent))->toBeFalse();
    expect($hrPpn->can('update', $besutEvent))->toBeFalse();
    expect($hrPpn->can('update', $ppnEvent))->toBeTrue();

    // Kemaman admin sees the global event but NOT Besut's event, and cannot edit global event
    $this->actingAs($kemamanAdmin);
    Filament::setTenant($kemaman);
    app(BranchContext::class)->setBranch($kemaman);
    app(PermissionRegistrar::class)->setPermissionsTeamId($kemaman->getKey());

    Livewire::test(Dashboard::class)
        ->assertSee('Perhimpunan Bulanan PPN')
        ->assertDontSee('Mesyuarat Agihan PPK');

    Livewire::test(ListCalendarEvents::class)
        ->assertCanSeeTableRecords([$globalEvent])
        ->assertCanNotSeeTableRecords([$besutEvent]);

    expect($kemamanAdmin->can('update', $globalEvent))->toBeFalse();
    expect($kemamanAdmin->can('update', $besutEvent))->toBeFalse();

    // Staff sees branch & global events + holidays on dashboard, but cannot manage calendar events
    $this->actingAs($staffUser);
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(Dashboard::class)
        ->assertSee('Perhimpunan Bulanan PPN')
        ->assertSee('Mesyuarat Agihan PPK')
        ->assertSee('Hari Keputeraan Uji');

    expect($staffUser->can('create', CalendarEvent::class))->toBeFalse();
});
