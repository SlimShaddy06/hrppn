<?php

declare(strict_types=1);

use App\Enums\AttendanceNoteCategory;
use App\Enums\AttendanceStatus;
use App\Filament\Pages\MyAttendance;
use App\Filament\Resources\AttendanceLogs\Pages\ListAttendanceLogs;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('saves attendance notes during clock-in, preserves them on empty clock-out, and updates them on clock-out', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    $employment = Employment::query()->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))->firstOrFail();
    $service = app(AttendanceService::class);

    $log = $service->clockIn(
        employment: $employment,
        timestamp: CarbonImmutable::parse('2027-12-20 08:25:00', 'Asia/Kuala_Lumpur'),
        enforceGeofence: false,
        noteCategory: AttendanceNoteCategory::Late,
        destination: 'Klinik Kesihatan Jerteh',
        notes: 'Rawatan pagi terlebih dahulu',
    );

    expect($log->note_category)->toBe(AttendanceNoteCategory::Late);
    expect($log->destination)->toBe('Klinik Kesihatan Jerteh');
    expect($log->notes)->toBe('Rawatan pagi terlebih dahulu');

    // Empty clock-out must preserve earlier note
    $afterOut = $service->clockOut(
        employment: $employment,
        timestamp: CarbonImmutable::parse('2027-12-20 17:05:00', 'Asia/Kuala_Lumpur'),
    );

    expect($afterOut->note_category)->toBe(AttendanceNoteCategory::Late);
    expect($afterOut->destination)->toBe('Klinik Kesihatan Jerteh');
    expect($afterOut->notes)->toBe('Rawatan pagi terlebih dahulu');

    // Clock-out with new movement note updates it
    $afterOutUpdate = $service->clockOut(
        employment: $employment,
        timestamp: CarbonImmutable::parse('2027-12-20 16:30:00', 'Asia/Kuala_Lumpur'),
        noteCategory: AttendanceNoteCategory::EarlyLeave,
        destination: 'Hospital Besut',
        notes: 'Keluar awal urusan keluarga',
    );

    expect($afterOutUpdate->note_category)->toBe(AttendanceNoteCategory::EarlyLeave);
    expect($afterOutUpdate->destination)->toBe('Hospital Besut');
    expect($afterOutUpdate->notes)->toBe('Keluar awal urusan keluarga');
});

it('allows staff to add notes via modal buttons, filters attendance by month, and displays notes to HR', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    $employment = Employment::query()->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))->firstOrFail();

    $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
    $todayStr = $now->toDateString();
    $prevMonthDate = $now->subMonth()->startOfMonth()->addDays(4);
    $prevMonthStr = $prevMonthDate->toDateString();

    $this->actingAs($staffUser);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    // Add today's note via modal button (overtime / outstation)
    Livewire::test(MyAttendance::class)
        ->callAction('editNote', data: [
            'work_date' => $todayStr,
            'note_category' => AttendanceNoteCategory::Outstation->value,
            'destination' => 'Wisma Darul Iman',
            'notes' => 'Mesyuarat penyelarasan projek pagi hingga petang',
        ])
        ->assertHasNoActionErrors();

    /** @var AttendanceLog $log */
    $log = AttendanceLog::query()
        ->where('employment_id', $employment->getKey())
        ->whereDate('work_date', $todayStr)
        ->firstOrFail();

    expect($log->clock_in_at)->toBeNull();
    expect($log->status)->toBe(AttendanceStatus::Absent);
    expect($log->note_category)->toBe(AttendanceNoteCategory::Outstation);
    expect($log->destination)->toBe('Wisma Darul Iman');

    // Add previous month overtime note via modal button
    Livewire::test(MyAttendance::class)
        ->callAction('editNote', data: [
            'work_date' => $prevMonthStr,
            'note_category' => AttendanceNoteCategory::Overtime->value,
            'destination' => 'Pejabat PPK Besut',
            'notes' => 'Kerja lebih masa laporan bulanan',
        ])
        ->assertHasNoActionErrors();

    // Current month view shows today's note and NOT previous month's note
    Livewire::test(MyAttendance::class)
        ->set('selectedYear', $now->year)
        ->set('selectedMonth', $now->month)
        ->assertSee('Wisma Darul Iman')
        ->assertDontSee('Kerja lebih masa laporan bulanan')
        ->call('previousMonth')
        ->assertSee('Kerja lebih masa laporan bulanan')
        ->assertSee($prevMonthDate->format('d/m/Y'));

    // Verify HR sees the staff note in Daily Roster and All Logs views
    $this->actingAs($besutAdmin);
    Filament::setTenant($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListAttendanceLogs::class)
        ->set('selectedDate', $todayStr)
        ->assertSee('Wisma Darul Iman')
        ->assertSee('Mesyuarat penyelarasan projek pagi hingga petang')
        ->set('search', 'Wisma Darul Iman')
        ->assertSee('Wisma Darul Iman');

    Livewire::test(ListAttendanceLogs::class)
        ->set('activeView', 'logs')
        ->assertSee('Wisma Darul Iman')
        ->assertSee('Kerja lebih masa laporan bulanan');
});
