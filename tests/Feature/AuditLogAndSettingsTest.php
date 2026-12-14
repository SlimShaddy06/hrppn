<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Setting;
use App\Services\SettingsService;
use App\Support\BranchContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\UserSeeder;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RoleAndPermissionSeeder::class,
        UserSeeder::class,
        SettingSeeder::class,
    ]);
});

it('records branch-scoped audit trail on setting and branch updates', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    $context = app(BranchContext::class);
    $context->setBranch($besut);

    /** @var Setting $setting */
    $setting = Setting::query()->where('key', 'working_hours_per_day')->firstOrFail();
    $setting->update(['value' => '9']);

    $activity = Activity::query()
        ->where('subject_type', Setting::class)
        ->where('subject_id', $setting->getKey())
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($activity)->not->toBeNull();
    expect($activity?->branch_id)->toBe($besut->getKey());

    // Audit log is isolated from Kemaman branch
    $context->setBranch($kemaman);
    expect(Activity::query()->whereKey($activity?->getKey())->exists())->toBeFalse();
});

it('resolves branch settings with global fallback and supports encrypted values', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $service = app(SettingsService::class);

    // Fallback to global setting
    expect($service->get('security', 'session_timeout_minutes', 15, $besut->getKey()))->toBe(30);

    // Branch override
    $service->set('security', 'session_timeout_minutes', 20, $besut->getKey(), 'integer');
    expect($service->get('security', 'session_timeout_minutes', 15, $besut->getKey()))->toBe(20);

    // Encrypted setting
    $saved = $service->set('integration', 'secret_token', 'rahsia-ppnt-123', $besut->getKey(), 'string', true);
    expect($saved->value)->not->toBe('rahsia-ppnt-123');
    expect($service->get('integration', 'secret_token', null, $besut->getKey()))->toBe('rahsia-ppnt-123');
});

it('seeds Terengganu branches with Friday and Saturday rest days', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();

    expect($ppn->state_code)->toBe('TRG');
    expect($ppn->weekend_days)->toBe(['friday', 'saturday']);
    expect($besut->state_code)->toBe('TRG');
    expect($besut->weekend_days)->toBe(['friday', 'saturday']);
});
