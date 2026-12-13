<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\User;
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
