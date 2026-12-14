# HRPPN — Sistem HR & Payroll Pertubuhan Peladang Negeri Terengganu (PPN)

Sistem Pengurusan Sumber Manusia dan Gaji (HRMS & Payroll) bersepadu multi-cawangan untuk **Pertubuhan Peladang Negeri Terengganu (PPN)** dan semua cawangan **Pertubuhan Peladang Kawasan (PPK)** di bawahnya.

---

## Teknologi Utama

- **Framework:** Laravel 13 (`v13.46`), PHP 8.4
- **Panel Pentadbir:** Filament v5 (`v5.12`) dengan Panel Tenancy terbina dalam (`/admin/{branch}`)
- **Tema UI:** Tema tersuai *Peladang Green* (`#15803D` Emerald & `#CA8A04` Emas Padi, fon `Plus Jakarta Sans`, sokongan mod gelap)
- **Dwibahasa:** Bahasa Melayu (lalai `ms`) & English (`en`) melalui `lang/ms` dan `lang/en`
- **RBAC:** `spatie/laravel-permission` (mod `teams` dengan `team_foreign_key = branch_id`) + `bezhansalleh/filament-shield`
- **Audit Trail:** `spatie/laravel-activitylog` v5 (rekod log bertanda `branch_id`)
- **Keselamatan:** 2FA TOTP terbina dalam Filament (diwajibkan untuk Super Admin, HR PPN & Pentadbir Cawangan), polisi kata laluan kukuh, had cubaan log masuk, auto-logout tidak aktif, penyulitan PDPA (No. KP, Pasport, Cukai, Akaun Bank), serta storan dokumen `private` dengan Signed URL
- **Wang & Excel:** `brick/money` (integer sen tanpa `float`), `maatwebsite/excel` (import pukal & templat Excel), `spatie/laravel-medialibrary`
- **Kualiti & Ujian:** Pest 4, Larastan (PHPStan level 6), Laravel Pint

---

## Pemasangan & Persediaan Tempatan

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install && npm run build
```

Jalankan pelayan pembangunan:

```bash
php artisan serve
```

Layari: `http://localhost:8000/admin`

---

## Semakan Kualiti & Ujian

```bash
# Ujian automatik Pest
php artisan test

# Analisis statik Larastan (Level 6)
php vendor/bin/phpstan analyse --memory-limit=512M

# Semakan gaya kod Pint
php vendor/bin/pint --test
```

---

## Akaun Demo (Fasa 1)

Kata laluan untuk semua akaun demo: **`Hrppn@2026!`**

| Peranan | E-mel | Cawangan Lalai | 2FA Wajib |
|---|---|---|---|
| **Admin Sistem** | `superadmin@ppn.test` | `PPN` (akses semua) | Ya |
| **HR PPN** | `hrppn@ppn.test` | `PPN` (akses semua) | Ya |
| **HR PPK** | `admin.bst@ppn.test` | `PPKBESUT` | Ya |
| **HR PPK** | `admin.ktg@ppn.test` | `PPKKTERENGGANU` | Ya |
| **HR PPK** | `admin.kmn@ppn.test` | `PPKKEMAMAN` | Ya |
| **User** | `staf.bst@ppn.test` | `PPKBESUT` | Pilihan |

> **Nota 2FA Demo:** Akaun dengan 2FA wajib (`superadmin@ppn.test`, `hrppn@ppn.test`, `admin.bst@ppn.test`, `admin.ktg@ppn.test`, `admin.kmn@ppn.test`) belum ditetapkan kod rahsia TOTP secara lalai supaya pengguna kali pertama dapat menguji aliran pendaftaran 2FA (imbas QR + simpan kod pemulihan).

---

## Andaian & Status Fasa (Fasa 1 – Fasa 4)

- **Status Pembangunan Semasa:**
  - **Fasa 1 (Asas):** Selesai — Multi-tenancy cawangan, RBAC, 2FA, audit log, tetapan, dwibahasa BM/EN, tema Peladang Green.
  - **Fasa 2 (Organisasi & Staf):** Selesai — Jabatan/Unit/Jawatan, Gred (pilihan), Taraf Jawatan, rekod staf PDPA, dokumen private, sejarah perkhidmatan & gaji, pertukaran cawangan, import Excel, dan kenaikan gaji tahunan pukal.
  - **Fasa 3 (Cuti):** Selesai — Cuti umum Terengganu/kebangsaan, jenis & polisi cuti, baki & bawa hadapan tutup tahun, kalendar cuti, permohonan staf (`MyLeaves`), dan pautan cuti tanpa gaji ke payroll.
  - **Fasa 4 (Gaji & Payroll):** Selesai — Elaun/potongan boleh konfigurasi, pinjaman beransuran, OT Akta Kerja 1955, pro-rata gaji, jadual berkanun berversi (KWSP/PERKESO/SIP/PCB), amaran gaji minimum, *queued batch* (`ComputePayrollRunJob`), laporan *variance*, *off-cycle payroll*, dan paparan awal slip gaji (`MyPayslips`).
  - **Fasa 5 (Payslip & Laporan Berkanun):** Selesai — PDF slip gaji dwibahasa (A4/A5, angka + perkataan, YTD, baki cuti), PDF pukal & ZIP berpassword, emel slip gaji pukal (queued), Penyata Pengesahan Gaji, KWSP e-Caruman, PERKESO/SIP ASSIST, LHDN CP39/EA/E/CP8D/CP22/CP22A, Senarai Bayaran Gaji (Excel/PDF), dan interface `BankExportFormat`.
  - **Fasa 6 (Portal Layan Diri Staf / ESS Penuh):** Selesai — Kemas kini profil/bank/alamat/waris/anak dengan kelulusan pentadbir, Borang TP1 (disepadukan ke `PcbCalculator`), OT kendiri (`MyOvertimes`), serta Peti Kelulusan Penyelia & Pemangku Pelulus (`SupervisorApprovals`).
  - **Fasa 7 (Tuntutan, Kehadiran & Surat):** Selesai — Tuntutan (mileage berperingkat, had tahunan, resit private, integrasi payroll), Kehadiran + Geofence (clock-in/out GPS & import CSV biometrik), serta Templat Surat & Penjanaan PDF rasmi dengan kepala surat cawangan.
  - **Fasa 8 – Fasa 9:** Seterusnya (Prestasi/LNPT, Latihan & Pembangunan, Disiplin, Dashboard & Laporan penuh, Pengukuhan & UAT).

1. **Pangkalan data pembangunan tempatan:** Menggunakan SQLite (`database/database.sqlite`) untuk kelajuan pembangunan tempatan dan `:memory:` untuk ujian Pest; skema migrasi serasi sepenuhnya dengan MySQL 8 / MariaDB 10.6+.
2. **Senarai cawangan seeder:** Sementara senarai sebenar kod/nama PPK disahkan oleh pemilik projek, seeder memasukkan `PPN` (Ibu Pejabat Negeri) serta 3 contoh cawangan (`PPKBESUT`, `PPKKTERENGGANU`, `PPKKEMAMAN`) dengan tetapan lalai Terengganu (`state_code = TRG`, hari rehat mingguan `["friday", "saturday"]`).
3. **Tempoh auto-logout tidak aktif:** Ditetapkan lalai kepada **30 minit** (`HRPPN_SESSION_TIMEOUT_MINUTES=30` atau melalui tetapan `security.session_timeout_minutes`), dan boleh diubah pada peringkat global atau cawangan.
4. **Polisi kata laluan:** Minimum 10 aksara merangkumi huruf besar, huruf kecil, nombor, dan simbol.
5. **Pengesahan Dwi-Faktor (2FA):** Menggunakan Filament v5 native `AppAuthentication` (TOTP + kod pemulihan) yang diwajibkan untuk `super_admin`, `hr_ppn`, dan `branch_admin`, serta pilihan untuk peranan lain.
6. **Skop peranan negeri (`HR PPN`):** Apabila pengguna `HR PPN` bertukar ke cawangan PPK yang lain melalui tenant switcher, keizinan `hr_ppn` daripada entiti induk `PPN` dikekalkan secara automatik sementara data kekal ditapis kepada cawangan yang dipilih.
7. **Format No. Staf & persaraan (Fasa 2):** Format lalai No. Staf auto ialah `{KOD_CAWANGAN}-{XXXX}` (cth. `PPKBESUT-0001`), dan umur persaraan lalai ialah **60 tahun** daripada tarikh lahir (boleh disunting secara manual pada rekod perkhidmatan).
8. **Sistem tanpa gred wajib (Fasa 2):** Jadual `grades` bersifat pilihan dengan medan gaji nullable; semua rekod staf demo disemai tanpa gred dan menggunakan `current_basic_salary_sen` terus pada rekod `employments`.
9. **Tetapan Lalai Payroll (Fasa 4):** Gaji minimum lalai ditetapkan kepada `RM 1,700.00` (`payroll.minimum_wage_sen = 170000`), kaedah pro-rata lalai ialah `calendar_days` (`payroll.prorate_method`), dan had gaji kelayakan OT Akta Kerja 1955 ialah `RM 4,000.00` (`payroll.ot_salary_cap_sen = 400000`), semuanya boleh diubah melalui jadual `settings`.
