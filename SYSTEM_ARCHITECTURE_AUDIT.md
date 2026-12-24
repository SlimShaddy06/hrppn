# Dokumentasi Senibina & Semakan Amalan Terbaik Sistem HRPPN

Dokumen ini menyediakan gambaran teknikal lengkap sistem **HRPPN (Sistem Pengurusan Sumber Manusia & Gaji — Pertubuhan Peladang Negeri Terengganu & PPK)** untuk disemak oleh AI agent atau jurutera kanan dari segi senibina, keselamatan, prestasi, kos infrastruktur (**Railway + Supabase Free**), serta pengalaman pengguna (*UX*).

---

## 1. Konteks Perniagaan & Kekangan Infrastruktur

- **Domain:** HRMS & Payroll bersepadu multi-cawangan untuk **PPN Terengganu** (Ibu Pejabat Negeri, kod `PPN`) dan cawangan **PPK** di bawahnya (cth. `PPKBESUT`, `PPKKTERENGGANU`, `PPKKEMAMAN`).
- **Sasaran Deployment Produksi (Bajet Minimum):**
  - **Aplikasi:** 1 kontena ringan di **Railway** (`numReplicas = 1`, `sleepApplication = true` dalam [railway.toml](railway.toml)). Tiada kontena Redis atau queue worker berasingan.
  - **Pangkalan Data:** **Supabase PostgreSQL Free** (had storan 500 MB) disambung melalui **Session Pooler** port `5432` (`DB_SSLMODE=require`, `DB_EMULATE_PREPARES=false` dalam [.env.railway.example](.env.railway.example)).
  - **Fokus Teknikal:**
    1. Mengurangkan bilangan query, sambungan, dan *egress* bait ke Supabase.
    2. Mengurangkan penggunaan CPU, RAM, *cold-start*, dan trafik di Railway.
    3. Memastikan halaman terasa pantas beserta **Loading Page Skeleton** semasa navigasi SPA dan interaksi jadual.

---

## 2. Stack Teknologi Sebenar

Merujuk [composer.json](composer.json) dan [package.json](package.json):

| Lapisan | Teknologi / Pakej | Versi |
|---|---|---|
| Bahasa & Runtime | PHP (FPM Alpine di Docker) | `8.4` (`^8.3`) |
| Rangka Kerja | Laravel Framework | `13.x` (`^13.17`) |
| Panel UI & SPA | Filament + Livewire | `^5.12` (Livewire 4) |
| CSS & Bundler | Tailwind CSS (`@tailwindcss/vite`) + Vite | `^4.3.5` / `^8.0.0` |
| Multi-Tenancy & RBAC | `spatie/laravel-permission` (teams mode) + `bezhansalleh/filament-shield` | `^8.6` / `^4.3` |
| Audit Trail | `spatie/laravel-activitylog` | `^5.1` |
| Dokumen & Media | `spatie/laravel-medialibrary`, `barryvdh/laravel-dompdf`, `maatwebsite/excel` | `^11.23` / `^3.1` / `^4.0` |
| Kewangan | `brick/money` + nilai `integer` sen | `^0.15.2` |
| Ujian & Kualiti | Pest + Pest Laravel/Livewire, Larastan (PHPStan Level 6), Laravel Pint | `^4.7` / `^3.16` / `^1.27` |

---

## 3. Senibina Multi-Tenancy & Keselamatan

### 3.1 Multi-Tenancy Berasaskan Cawangan (`Branch`)
- Panel Filament dikonfigurasikan dalam [AdminPanelProvider.php](app/Providers/Filament/AdminPanelProvider.php) menggunakan `->tenant(Branch::class, slugAttribute: 'code')` pada laluan `/admin/{tenant}`.
- **Pengasingan Data Automatik:** Model berteras cawangan menggunakan trait [BelongsToBranch.php](app/Models/Concerns/BelongsToBranch.php) yang menambah *Global Scope* `'branch'` berdasarkan [BranchContext.php](app/Support/BranchContext.php) (didaftarkan sebagai `$this->app->scoped(...)` dalam [AppServiceProvider.php](app/Providers/AppServiceProvider.php)), serta memaksa `branch_id` semasa `creating` untuk menghalang manipulasi payload.
- **Middleware Tenancy & RBAC:** [SetBranchContext.php](app/Http/Middleware/SetBranchContext.php) menetapkan `BranchContext` dan `PermissionRegistrar::setPermissionsTeamId($teamId)`.
  - Jika pengguna mempunyai peranan terus di cawangan tersebut, `$teamId` ialah cawangan semasa.
  - Jika pengguna ialah `super_admin` yang meninjau cawangan PPK lain, `resolveEffectiveTeamId()` mengekalkan `team_id` kepada cawangan `PPN` (cached 300s di `hrppn:ppn_branch_id`).
  - [User.php](app/Models/User.php) menggunakan `loadBranchRolesMap()` untuk memuatkan peta peranan `(branch_id => roles[])` dalam **1 query sahaja** bagi setiap request dan berkongsi keputusan itu dengan `SetBranchContext`, `isSuperAdmin()`, dan `hasAnyBranchRole()`.

### 3.2 Keselamatan, PDPA & Kawalan Akses
- **Pengesahan & Sesi:**
  - Log masuk menyokong e-mel atau No. Kad Pengenalan melalui `ic_no_hash` dalam [Login.php](app/Filament/Pages/Auth/Login.php).
  - 2FA TOTP terbina dalam Filament (`AppAuthentication::make()->recoverable()`) dan `EnsureTwoFactorEnabled` middleware (boleh diaktifkan melalui `HRPPN_ENABLE_2FA`).
  - [EnforceSessionTimeout.php](app/Http/Middleware/EnforceSessionTimeout.php) menguatkuasakan had masa tidak aktif (lalai 30 minit, boleh dikonfigurasikan melalui [SettingsService.php](app/Services/SettingsService.php)) dan mengemas kini `users.last_activity_at` hanya jika selang `>= 5 minit` untuk mengelakkan `UPDATE` pada setiap request.
  - Polisi kata laluan lalai (`Password::defaults()`): minimum 10 aksara, huruf besar/kecil, nombor, dan simbol.
- **Perlindungan Data Sensitif (PDPA):**
  - Medan sensitif pada [Employee.php](app/Models/Employee.php) (`ic_no`, `passport_no`, `income_tax_no`, `bank_account_no`) dan `ProfileUpdateRequest` disulitkan (*encrypted cast*) dengan `ic_no_hash` untuk carian tepat.
  - Semua dokumen sensitif (dokumen staf, sijil latihan, rekod disiplin, dokumen cuti, resit tuntutan, lampiran OT, surat janaan) disimpan pada disk `private` dan dimuat turun melalui route bertandatangan (`signed` middleware) dalam [routes/web.php](routes/web.php) dengan kawalan Policy (`app/Policies/*`).

---

## 4. Peta Modul Domain & Lapisan Kod

Aplikasi memisahkan logik UI Filament daripada logik perniagaan melalui **Actions** (`app/Actions/`), **Services** (`app/Services/`), **Jobs** (`app/Jobs/`), dan **Policies** (`app/Policies/`):

- **Organisasi & Staf:** `BranchResource`, `DepartmentResource`, `UnitResource`, `GradeResource`, `PositionResource`, `EmploymentTypeResource`, `EmploymentResource` (termasuk `ListEmployments`, `RelationManagers`, import Excel `EmployeesImport`, kenaikan gaji pukal `BulkAnnualIncrementAction`, pertukaran cawangan `BranchTransferResource` / `ApproveBranchTransferAction`).
- **Pengurusan Cuti:** `PublicHolidayResource`, `LeaveTypeResource`, `LeavePolicyResource`, `LeaveEntitlementResource`, `LeaveApplicationResource`, `LeaveCalendar`, `ApplyTimeOff`, serta `LeaveApplicationService`, `LeaveDayCalculator`, `LeaveEntitlementService`.
- **Gaji & Berkanun:** `AllowanceTypeResource`, `DeductionTypeResource`, `StatutoryRateTableResource`, `PayrollRunResource`, `OvertimeRequestResource`, `Tp1DeclarationResource`, `StatutoryReports`, `ComputePayrollRunJob`, `SendPayslipEmailJob`, kalkulator `EpfCalculator`, `SocsoCalculator`, `EisCalculator`, `PcbCalculator`, `ProrateCalculator`, `OvertimeCalculator`, serta pengeksport `EpfCarumanExporter`, `PerkesoAssistExporter`, `LhdnCp39Exporter`, `BorangEaService`, `PayslipPdfService`, `PayslipPrintController`.
- **Tuntutan, Kehadiran & Surat:** `ClaimTypeResource`, `ClaimResource`, `AttendanceLogResource`, `LetterTemplateResource`, `GeneratedLetterResource`, `ClaimService`, `AttendanceService`, `ReverseGeocoderService`, `LetterGeneratorService`.
- **Portal Layan Diri Staf (ESS):** `MyProfile`, `MyRecord`, `MyAttendance`, `MyTp1`, `ApplyTimeOff`, `MyLeaveResource`, `MyClaimResource`, `MyOvertimeResource`, `MyPayslipResource`, `SupervisorApprovals`.
- **Sistem & Keselamatan:** `UserResource`, `RoleResource` (Shield), `SettingResource`, `ActivityResource`, `CalendarEventResource`, `OnlineUsers`.

---

## 5. Amalan Prestasi, Loading Skeleton & Penjimatan Sumber

### 5.1 Loading Page Skeleton & Pengalaman SPA
1. **SPA Mode Tanpa Prefetch Hover:**
   - [AdminPanelProvider.php](app/Providers/Filament/AdminPanelProvider.php) mengaktifkan `->spa()` (dengan `hasPrefetching = false` secara lalai) supaya navigasi hanya memuatkan kandungan halaman melalui XHR dan **tidak** menembak request tambahan ke Railway/Supabase hanya kerana tetikus lalu di atas menu sidebar.
2. **Page Navigation Skeleton (Livewire SPA + Klik Pautan Biasa):**
   - [page-skeleton.blade.php](resources/views/filament/components/page-skeleton.blade.php) disuntik melalui `PanelsRenderHook::CONTENT_START` dan dikawal oleh [navigation-skeleton-script.blade.php](resources/views/filament/components/navigation-skeleton-script.blade.php) pada `PanelsRenderHook::SCRIPTS_AFTER`.
   - Apabila `livewire:navigate` tercetus (atau klik pautan dalaman bukan muat turun/tab baharu), kelas `hrppn-is-navigating` ditambah selepas lengah pintar `120ms` (supaya klik pantas tidak berkelip) untuk menyembunyikan kandungan lama dan memaparkan *shimmer skeleton* Dashmix (`2.8s` shimmer lembut + `220ms` fade-in, serasi mod gelap & `prefers-reduced-motion`). Kelas dibuang pada `livewire:navigating` (sebelum *snapshot* sejarah pelayar), `livewire:navigated`, `pageshow`, atau tamat tempoh keselamatan 15s.
   - Pautan dalaman di [dashboard.blade.php](resources/views/filament/pages/dashboard.blade.php) turut menggunakan `wire:navigate` supaya sentiasa kekal dalam aliran SPA.
3. **Table & In-Page Livewire Skeleton:**
   - [AppServiceProvider.php](app/Providers/AppServiceProvider.php) mengkonfigurasi semua jadual Filament secara global melalui `Table::configureUsing(...)` dengan `->loadingSkeleton()`, `defaultPaginationPageOption(15)`, dan `paginationPageOptions([10, 15, 25, 50])`.
   - Halaman tersuai [dashboard.blade.php](resources/views/filament/pages/dashboard.blade.php), [my-record.blade.php](resources/views/filament/pages/my-record.blade.php), dan [leave-calendar.blade.php](resources/views/filament/pages/leave-calendar.blade.php) mempunyai lapisan *skeleton* `wire:loading.delay.shortest` bagi penukaran tab, penapisan, dan navigasi minggu/bulan.

### 5.2 Penjimatan Supabase (PostgreSQL)
1. **Penyingkiran Query Sesi pada Setiap Request:**
   - [.env.railway.example](.env.railway.example) menetapkan `SESSION_DRIVER=file`, `CACHE_STORE=file`, dan `QUEUE_CONNECTION=sync` untuk 1 replika Railway — mengelakkan 2–3 query `SELECT`/`UPDATE`/`DELETE` pada jadual `sessions` bagi setiap request HTTP/Livewire.
   - [OnlineUsers.php](app/Filament/Pages/OnlineUsers.php) menyemak pemandu sesi dan beralih secara anggun kepada `users.last_activity_at` + log auth apabila `session.driver !== 'database'`, serta mengehadkan query log log masuk dengan `.limit(...)`.
2. **Cache Berversi & Memoization Tanpa Redis (`HrppnCache`):**
   - [HrppnCache.php](app/Support/HrppnCache.php) menggunakan versi integer dalam `CACHE_STORE=file` dan mendaftarkan pendengar model Eloquent (`saved`, `deleted`, `eloquent.restored`) melalui `HrppnCache::registerModelInvalidators()` untuk membatalkan cache secara tepat tanpa memerlukan Redis cache tags.
   - **`User::hasLinkedEmployee()`** menggantikan ~10+ query berulang `Employee::where('user_id', ...)->exists()` yang sebelumnya berjalan pada setiap render sidebar di `MyProfile`, `MyRecord`, `MyAttendance`, `MyTp1`, `ApplyTimeOff`, `MyLeaveResource`, `MyClaimResource`, `MyOvertimeResource`, `MyPayslipResource`, dan `SupervisorApprovals`.
   - **[SupervisorApprovals.php](app/Filament/Pages/SupervisorApprovals.php):** `subordinateEmploymentIds()` di-cache berasaskan versi pengguna & rujukan.
   - **[Dashboard.php](app/Filament/Pages/Dashboard.php):** 3 query kiraan status `Employment` + kiraan `position_id IS NOT NULL` disatukan menjadi **1 query agregat `GROUP BY status` (`->toBase()`)**, manakala metrik papan pemuka pentadbir dan data kalendar mingguan di-cache selama 60s sebagai nilai primitif/array sahaja (mematuhi `'serializable_classes' => false` dalam [config/cache.php](config/cache.php)) dengan pembatalan automatik apabila rekod berkaitan berubah.
   - **[SettingsService.php](app/Services/SettingsService.php):** Tetapan cawangan dan global di-cache selama 300s dan dibersihkan pada `set()`.
3. **Pengurangan Egress Data Besar (`photo_data`, `logo_data`) & N+1:**
   - Oleh sebab kontena Railway bersifat *ephemeral*, gambar staf (`employees.photo_data`) dan logo cawangan (`branches.logo_data`) disimpan sebagai sandaran base64 dalam PostgreSQL.
   - Untuk mengelakkan penghantaran megabait base64 dari Supabase pada setiap muatan halaman, `User::getTenants()` mengecualikan `logo_data`, [ListEmployments.php](app/Filament/Resources/Employments/Pages/ListEmployments.php) melakukan *eager loading* hubungan (`branch`, `department`, `position`, `employmentType`, `employee` tanpa `photo_data`) serta caching tab cawangan, manakala `Branch::ensureLogoExistsOnDisk()` ([Branch.php](app/Models/Branch.php)) dan `Employee::ensurePhotoExistsOnDisk()` ([Employee.php](app/Models/Employee.php)) menyemak disk terlebih dahulu dan hanya memuat turun `logo_data`/`photo_data` secara *lazy* jika fail hilang dari disk.
4. **Indeks Komposit PostgreSQL:**
   - Migrasi [2026_12_24_085647_add_performance_indexes_to_hrppn_tables.php](database/migrations/2026_12_24_085647_add_performance_indexes_to_hrppn_tables.php) menambah indeks komposit pada `employments`, `leave_applications`, `claims`, `overtime_requests`, `tp1_declarations`, `branch_transfers`, `employee_documents`, `payroll_items`, dan `activity_log`.
5. **Kawalan Pertumbuhan Audit Log:**
   - `ACTIVITYLOG_BUFFER_ENABLED=true` dan `ACTIVITYLOG_CLEAN_AFTER_DAYS=180` dalam [.env.railway.example](.env.railway.example).

### 5.3 Penjimatan & Penalaan Kontena Railway
- **Build Multi-Stage ([Dockerfile](Dockerfile)):** Memisahkan `composer_deps` (`--no-dev --optimize-autoloader`), `frontend_build` (`npm run build`), dan imej akhir `php:8.4-fpm-alpine` + Nginx, serta menjalankan `filament:assets`, `filament:cache-components`, dan `icons:cache` semasa build.
- **Boot Optimization ([docker/entrypoint.sh](docker/entrypoint.sh)):** Menjalankan `config:cache`, `route:cache`, `view:cache`, dan `event:cache` sebelum memulakan `php-fpm` dan `nginx`, supaya Railway tidak membakar CPU menyusun templat Blade Filament ketika menerima trafik pertama selepas bangun tidur (*cold wake*).
- **PHP & OPcache ([docker/php/php.ini](docker/php/php.ini)):** `memory_limit = 384M`, `opcache.validate_timestamps = 0`, `opcache.enable_file_override = 1`, `opcache.fast_shutdown = 1`, `realpath_cache_size = 4096K`, `realpath_cache_ttl = 600`.
- **Nginx ([docker/nginx/default.conf](docker/nginx/default.conf)):** `sendfile on`, `tcp_nopush on`, `tcp_nodelay on`, `gzip_comp_level 5` (termasuk `font/woff2` dan `image/svg+xml`), dan `Cache-Control: public, immutable` selama 1 tahun untuk `/build`, `/images`, `/css/filament`, `/js/filament`, `/fonts/filament`, `/vendor`.
- **App Sleeping ([railway.toml](railway.toml)):** `sleepApplication = true` dan `numReplicas = 1` menidurkan kontena selepas tempoh tiada trafik.

---

## 6. Trade-Off & Kekangan Diketahui (Untuk Semakan AI Reviewer)

Perkara berikut sengaja direka berdasarkan kekangan bajet 1 kontena Railway + Supabase Free dan wajar dinilai dalam semakan:

1. **`SESSION_DRIVER=file` & `CACHE_STORE=file` + `FILESYSTEM_DISK=local`:**
   - Sangat menjimatkan Supabase dan amat laju untuk `numReplicas = 1`, tetapi sesi log masuk dan fail muat naik tempatan (selain gambar profil/logo yang ada sandaran DB) akan terputus/hilang apabila kontena Railway di-*redeploy* (skala mendatar >1 replika juga tidak disokong tanpa Redis/S3).
2. **`QUEUE_CONNECTION=sync`:**
   - Menghapuskan keperluan kontena worker kedua di Railway, tetapi tugas berat seperti `ComputePayrollRunJob` (jika banyak pekerja) atau `SendPayslipEmailJob` (emel pukal) berjalan secara segerak dalam proses PHP-FPM dan tertakluk kepada `max_execution_time = 120` / `fastcgi_read_timeout 120`.
3. **Panggilan Geokod Songsang Pada Render Jadual (`AttendanceLogResource`):**
   - [AttendanceLogResource.php](app/Filament/Resources/AttendanceLogs/AttendanceLogResource.php) memanggil `ReverseGeocoderService::resolveForLog()` dalam `description()` kolum jadual. Walaupun [ReverseGeocoderService.php](app/Services/Attendance/ReverseGeocoderService.php) mengehadkan maksimum 10 lookup tidak di-cache per request dan menyimpan keputusan ke cache fail + kolum DB, rekod lama tanpa nama lokasi masih berpotensi mencetuskan panggilan HTTP luar (Nominatim/BigDataCloud) semasa jadual dibuka.
4. **Muatan Eager Pada `LeaveApplicationResource`:**
   - [LeaveApplicationResource.php](app/Filament/Resources/LeaveApplications/LeaveApplicationResource.php) memuatkan `employment.leaveEntitlements` bagi setiap baris tanpa menapis tahun semasa secara terus pada hubungan (*relationship*), yang boleh memuatkan rekod hak cuti tahun-tahun terdahulu apabila data membesar beberapa tahun.
5. **Pengemaskinian Pukal Query Builder vs Event Eloquent:**
   - `HrppnCache::registerModelInvalidators()` mendengar event Eloquent (`saved`, `deleted`, `restored`). Jika ada perkhidmatan yang melakukan `Model::where(...)->update(...)` secara terus melalui Query Builder, cache papan pemuka akan kekal selama maksimum `60` saat (`DASHBOARD_TTL_SECONDS`) sebelum tamat tempoh automatik.
6. **Pembersihan Log Audit (`activity_log`):**
   - `ACTIVITYLOG_CLEAN_AFTER_DAYS=180` ditetapkan, tetapi tiada penjadualan cron automatik aktif dalam kontena Railway kerana tiada worker/scheduler; pembersihan `php artisan activitylog:clean` perlu dijalankan secara manual/berjadual jika perlu untuk kekal di bawah had 500 MB Supabase Free.
7. **Livewire `history.state` & Skeleton:**
   - Skeleton navigasi menggunakan lengah `120ms` sebelum dipaparkan dan dibersihkan pada `livewire:navigating` (sebelum Livewire mengambil *snapshot* `history.state`), `livewire:navigated`, dan `pageshow`. Jika sambungan ke pelayan terputus secara senyap tanpa ralat navigasi standard, pemasa keselamatan 15 saat akan menyembunyikan skeleton semula.

---

## 7. Prompt / Senarai Semak Untuk AI Agent Penyemak

Apabila anda meminta AI agent menyemak dokumen ini, ia boleh menilai berdasarkan soalan berikut:
1. **Keselamatan Multi-Tenancy & PDPA:** Adakah `BelongsToBranch`, `SetBranchContext`, penyulitan medan `Employee`, dan Signed URL mencukupi untuk mengelakkan kebocoran data rentas cawangan PPK?
2. **Kecekapan Supabase (PostgreSQL):** Berdasarkan strategi `SESSION_DRIVER=file`, `HrppnCache`, pemisahan `photo_data`/`logo_data`, dan indeks komposit, apakah lagi query N+1 atau *egress* tersembunyi (cth. `AttendanceLogResource`, `LeaveApplicationResource`, `MyRecord`) yang berbaloi dioptimumkan?
3. **Kestabilan Railway (1 Kontena + App Sleeping):** Adakah konfigurasi `Dockerfile`, `entrypoint.sh`, `php.ini`, dan `nginx` mempunyai risiko kebocoran memori, masalah kebenaran fail, atau *cold start* yang boleh diperbaiki lagi?
4. **UX & SPA Loading Skeleton:** Adakah pendekatan `livewire:navigate` + `Page Skeleton` + `Table::configureUsing(...)->loadingSkeleton()` sudah selaras dengan amalan terbaik Filament v5 / Livewire 4, atau adakah kes pinggir (*edge cases*) seperti muat turun fail/modal/tab yang perlu perhatian?
5. **Kebolehselenggaraan & Skala Masa Depan:** Apakah laluan naik taraf paling bersih apabila sistem berkembang daripada fasa demo (1 replika) kepada trafik tinggi (>1 replika, Redis, S3/R2, dan Queue Worker)?
