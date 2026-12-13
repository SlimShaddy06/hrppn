# CHANGELOG

Semua perubahan penting bagi projek **HRPPN** didokumentasikan dalam fail ini.

## [0.1.0] - Fasa 1: Asas (Foundation) — 2026-12-14

### Ditambah
- **Teras Laravel 13 & Filament v5:** Panel `/admin` dengan sokongan multi-tenancy berasaskan cawangan (`/admin/{branch:code}`) dan tetapan zon waktu `Asia/Kuala_Lumpur`, format tarikh `d/m/Y`, mata wang `MYR`.
- **Tema Tersuai "Peladang Green":** Konfigurasi tema CSS Vite (`resources/css/filament/admin/theme.css`) dengan warna Emerald `#15803D`, Emas Padi `#CA8A04`, fon `Plus Jakarta Sans`, mod gelap, lencana cawangan di topbar, dan halaman log masuk berjenama.
- **Dwibahasa (BM & EN):** Fail terjemahan `lang/ms/hrppn.php` dan `lang/en/hrppn.php` (lalai `ms`), penukar bahasa di topbar (`POST /locale/{locale}`), dan penyimpanan ke `users.locale`.
- **Pengasingan Data Multi-Cawangan:**
  - Jadual `branches` dan pivot `branch_user` dengan sokongan hari rehat mingguan boleh ubah (lalai Terengganu: Jumaat & Sabtu).
  - Trait `BelongsToBranch` dengan Global Scope (`branch`) dan auto-isian `branch_id` daripada `BranchContext` semasa `creating`.
  - Middleware `SetBranchContext` untuk menyegerakkan `BranchContext` dan `PermissionRegistrar` team ID bagi setiap permintaan tenant.
  - Polisi `BranchPolicy`, `UserPolicy`, `SettingPolicy`, `ActivityPolicy`, dan `RolePolicy`.
- **RBAC & Keselamatan:**
  - `spatie/laravel-permission` dengan `teams = true` (`team_foreign_key = branch_id`) dan `filament-shield` bagi 8 peranan rasmi sistem.
  - 2FA TOTP wajib (`EnsureTwoFactorEnabled`) bagi `Super Admin`, `HR PPN`, dan `Pentadbir Cawangan`.
  - Auto-logout tidak aktif (`EnforceSessionTimeout`), polisi kata laluan kukuh, dan log peristiwa pengesahan (`LogAuthenticationActivity`).
- **Audit Trail & Tetapan Sistem:**
  - Model `Activity` dan `ActivityResource` (baca sahaja) bertanda `branch_id`.
  - Model `Setting`, `SettingsService` (sokongan global fallback & penyulitan nilai), dan `SettingResource`.
- **Seeder Demo & Ujian Pest:**
  - Seeder `BranchSeeder`, `RoleAndPermissionSeeder`, `UserSeeder`, dan `SettingSeeder`.
  - 18 ujian automatik Pest (`BranchIsolationTest`, `AuthenticationAndSecurityTest`, `LocalizationTest`, `AuditLogAndSettingsTest`, `ExampleTest`) — semua lulus bersama Pint & Larastan (level 6).
