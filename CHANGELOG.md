# CHANGELOG

Semua perubahan penting bagi projek **HRPPN** didokumentasikan dalam fail ini.

## [0.2.0] - Fasa 2: Organisasi & Staf — 2026-12-14

### Ditambah
- **Struktur Organisasi:**
  - Modul `Department` (`departments`), `Unit` (`units`), `Position` (`positions` dengan `approved_headcount`, kiraan diisi & kekosongan) diasingkan mengikut cawangan (`BelongsToBranch`).
  - Modul `Grade` (`grades` — pilihan, medan gaji nullable) dan `EmploymentType` (`employment_types` — 7 taraf jawatan rasmi dengan flag kelayakan KWSP/PERKESO/SIP/Cuti/Elaun).
- **Pengurusan Staf & PDPA:**
  - Pemisahan rekod orang (`Employee`) dan rekod perkhidmatan per cawangan (`Employment` dengan `unique(branch_id, staff_no)`).
  - Penyulitan PDPA (`ic_no`, `passport_no`, `income_tax_no`, `bank_account_no`), `ic_no_hash` unik global, serta paparan bertopeng (`XXXXXX-XX-1234` & `••••1234`) bagi peranan tidak berkuasa.
  - Penguraian automatik No. KP Malaysia (`MalaysianIcParser`) untuk tarikh lahir, jantina, dan tarikh bersara (umur 60 tahun), serta pengendalian wang tepat dalam sen (`MoneyHelper` + `brick/money`).
  - Pengurusan keluarga & kelayakan melalui RelationManager: Pasangan, Anak (pelepasan PCB), Waris Kecemasan, Pendidikan, dan Pengalaman Kerja.
  - Storan dokumen staf (`EmployeeDocument`) pada disk `private` dengan amaran tarikh luput dan muat turun melalui Signed URL + `EmployeeDocumentPolicy` ([EmployeeDocumentController.php](file:///c:/Users/clien/OneDrive/Desktop/hrppn/app/Http/Controllers/EmployeeDocumentController.php)).
- **Sejarah Gaji, Sejarah Perkhidmatan, Pertukaran Cawangan & Penamatan:**
  - `UpdateBasicSalaryAction`, `RecordServiceEventAction`, `RequestBranchTransferAction`, `ApproveBranchTransferAction`, dan `TerminateEmploymentAction` (menggunakan database transaction).
  - Aliran pertukaran cawangan (`BranchTransferResource`): permohonan PPK asal → kelulusan HR PPN → arkib automatik rekod lama (`is_archived = true`, baca sahaja) & penciptaan rekod aktif di PPK baharu.
- **Import Pukal Excel & Seeder Demo:**
  - `EmployeeTemplateExport` dan `EmployeesImport` (`maatwebsite/excel`) dengan validasi per baris dan laporan ralat.
  - Seeder `EmploymentTypeSeeder`, `OrganizationSeeder`, dan `EmployeeSeeder` (30 staf demo merentas 4 cawangan tanpa gred wajib).
- **Ujian Pest:** Ditambah `MalaysianIcAndMoneyTest` dan `PhaseTwoOrganizationAndStaffTest` (jumlah 28 ujian, 136 assertions lulus bersama Pint & Larastan level 6).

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
