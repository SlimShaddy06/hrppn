# HRPPN — Sistem HR & Payroll Pertubuhan Peladang Negeri Terengganu (PPNT)

Sistem Pengurusan Sumber Manusia dan Gaji (HRMS & Payroll) bersepadu multi-cawangan untuk **Pertubuhan Peladang Negeri Terengganu (PPNT)** dan semua cawangan **Pertubuhan Peladang Kawasan (PPK)** di bawahnya.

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
| **Super Admin** | `superadmin@ppnt.test` | `PPNT` (akses semua) | Ya |
| **HR PPN (Negeri)** | `hrppn@ppnt.test` | `PPNT` (akses semua) | Ya |
| **Pentadbir Cawangan** | `admin.bst@ppnt.test` | `PPK-BST` | Ya |
| **Pentadbir Cawangan** | `admin.kmn@ppnt.test` | `PPK-KMN` | Ya |
| **Pegawai Payroll** | `payroll.bst@ppnt.test` | `PPK-BST` | Pilihan |
| **Pelulus Cawangan** | `pelulus.bst@ppnt.test` | `PPK-BST` | Pilihan |
| **Penyelia Unit** | `penyelia.bst@ppnt.test` | `PPK-BST` | Pilihan |
| **Staf (ESS)** | `staf.bst@ppnt.test` | `PPK-BST` | Pilihan |
| **Auditor (Read-Only)** | `auditor@ppnt.test` | `PPNT` | Pilihan |

> **Nota 2FA Demo:** Akaun dengan 2FA wajib (`superadmin@ppnt.test`, `hrppn@ppnt.test`, `admin.bst@ppnt.test`, `admin.kmn@ppnt.test`) belum ditetapkan kod rahsia TOTP secara lalai supaya pengguna kali pertama dapat menguji aliran pendaftaran 2FA (imbas QR + simpan kod pemulihan).

---

## Andaian (Fasa 1 & Fasa 2)

1. **Pangkalan data pembangunan tempatan:** Menggunakan SQLite (`database/database.sqlite`) untuk kelajuan pembangunan tempatan dan `:memory:` untuk ujian Pest; skema migrasi serasi sepenuhnya dengan MySQL 8 / MariaDB 10.6+.
2. **Senarai cawangan seeder:** Sementara senarai sebenar kod/nama PPK disahkan oleh pemilik projek, seeder memasukkan `PPNT` (Ibu Pejabat Negeri) serta 3 contoh cawangan (`PPK-BST`, `PPK-KTG`, `PPK-KMN`) dengan tetapan lalai Terengganu (`state_code = TRG`, hari rehat mingguan `["friday", "saturday"]`).
3. **Tempoh auto-logout tidak aktif:** Ditetapkan lalai kepada **30 minit** (`HRPPN_SESSION_TIMEOUT_MINUTES=30` atau melalui tetapan `security.session_timeout_minutes`), dan boleh diubah pada peringkat global atau cawangan.
4. **Polisi kata laluan:** Minimum 10 aksara merangkumi huruf besar, huruf kecil, nombor, dan simbol.
5. **Pengesahan Dwi-Faktor (2FA):** Menggunakan Filament v5 native `AppAuthentication` (TOTP + kod pemulihan) yang diwajibkan untuk `super_admin`, `hr_ppn`, dan `branch_admin`, serta pilihan untuk peranan lain.
6. **Skop peranan negeri (`HR PPN`):** Apabila pengguna `HR PPN` bertukar ke cawangan PPK yang lain melalui tenant switcher, keizinan `hr_ppn` daripada entiti induk `PPNT` dikekalkan secara automatik sementara data kekal ditapis kepada cawangan yang dipilih.
7. **Format No. Staf & persaraan (Fasa 2):** Format lalai No. Staf auto ialah `{KOD_CAWANGAN}-{XXXX}` (cth. `PPK-BST-0001`), dan umur persaraan lalai ialah **60 tahun** daripada tarikh lahir (boleh disunting secara manual pada rekod perkhidmatan).
8. **Sistem tanpa gred wajib (Fasa 2):** Jadual `grades` bersifat pilihan dengan medan gaji nullable; semua rekod staf demo disemai tanpa gred dan menggunakan `current_basic_salary_sen` terus pada rekod `employments`.
