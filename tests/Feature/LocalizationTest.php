<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\EmploymentTypeSeeder;
use Database\Seeders\OrganizationSeeder;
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

it('defaults to Bahasa Melayu and switches cleanly between BM and EN', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPK-BST')->firstOrFail();
    /** @var User $user */
    $user = User::query()->where('email', 'payroll.bst@ppnt.test')->firstOrFail();

    expect($user->locale)->toBe('ms');

    $this->actingAs($user)
        ->get("/admin/{$besut->code}")
        ->assertOk()
        ->assertSee('Cawangan Aktif');

    $this->actingAs($user)
        ->post(route('locale.switch', 'en'))
        ->assertRedirect();

    expect($user->fresh()->locale)->toBe('en');

    $this->actingAs($user->fresh())
        ->get("/admin/{$besut->code}")
        ->assertOk()
        ->assertSee('Active Branch');

    $this->actingAs($user->fresh())
        ->post(route('locale.switch', 'ms'))
        ->assertRedirect();

    expect($user->fresh()->locale)->toBe('ms');
});

it('rejects unsupported locales with 404', function (): void {
    $this->post('/locale/fr')->assertNotFound();
});

it('maintains identical translation keys across ms and en language files', function (): void {
    /** @var array<string, mixed> $ms */
    $ms = require lang_path('ms/hrppn.php');
    /** @var array<string, mixed> $en */
    $en = require lang_path('en/hrppn.php');

    $flatten = function (array $array, string $prefix = '') use (&$flatten): array {
        $keys = [];
        foreach ($array as $key => $value) {
            $fullKey = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if (is_array($value)) {
                $keys = array_merge($keys, $flatten($value, $fullKey));
            } else {
                $keys[] = $fullKey;
            }
        }

        return $keys;
    };

    $msKeys = $flatten($ms);
    $enKeys = $flatten($en);

    expect(array_diff($msKeys, $enKeys))->toBeEmpty();
    expect(array_diff($enKeys, $msKeys))->toBeEmpty();
});

it('renders Phase 1 and Phase 2 Filament pages in English without leftover Malay UI labels', function (): void {
    $this->seed([
        EmploymentTypeSeeder::class,
        OrganizationSeeder::class,
    ]);

    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPK-BST')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppnt.test')->firstOrFail();
    $besutAdmin->forceFill([
        'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
        'locale' => 'en',
    ])->save();

    $malayUiTerms = [
        'Cawangan Aktif',
        'Direktori Staf',
        'Jabatan & Bahagian',
        'Jawatan & Perjawatan',
        'Taraf Jawatan',
        'Tetapan Sistem',
        'Log Audit',
        'Auto-jana jika dibiarkan kosong',
        'Pentadbiran & Sumber Manusia',
        'Kewangan & Akaun',
        'Kerani Pentadbiran',
        'Pelatih / Latihan Industri',
    ];

    foreach ([
        "/admin/{$besut->code}",
        "/admin/{$besut->code}/employments",
        "/admin/{$besut->code}/employments/create",
        "/admin/{$besut->code}/departments",
        "/admin/{$besut->code}/units",
        "/admin/{$besut->code}/positions",
        "/admin/{$besut->code}/grades",
        "/admin/{$besut->code}/employment-types",
        "/admin/{$besut->code}/branch-transfers",
        "/admin/{$besut->code}/settings",
        "/admin/{$besut->code}/activities",
    ] as $url) {
        $response = $this->actingAs($besutAdmin)->get($url);
        $response->assertOk();

        $text = strip_tags($response->getContent() ?: '');
        foreach ($malayUiTerms as $term) {
            expect($text)->not->toContain($term);
        }
    }
});
