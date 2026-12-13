# PROMPT UNTUK AGENT: Sistem HR & Payroll Pertubuhan Peladang (HRPPN)

> Salin keseluruhan dokumen ini dan berikan kepada agent pembangunan anda.
> Bahagian bertanda **[SAHKAN]** perlu disemak/diisi oleh pemilik projek sebelum fasa berkaitan dimulakan.

---

## 0. PERANAN & ARAHAN UTAMA KEPADA AGENT

Anda ialah Senior Laravel Engineer. Bina sistem **HRPPN** — sistem Pengurusan Sumber Manusia & Gaji (HRMS + Payroll) lengkap berasaskan Laravel untuk **Pertubuhan Peladang Negeri (PPN)** dan semua **Pertubuhan Peladang Kawasan (PPK)** di bawahnya.

Prinsip kerja:
1. Bina **mengikut fasa** (Seksyen 12). Siapkan, uji dan demo setiap fasa sebelum ke fasa seterusnya.
2. **Pengasingan data antara cawangan adalah keperluan KRITIKAL.** Tiada satu pun query boleh membocorkan data cawangan lain. Wajib ada automated test untuk ini.
3. **Semua kadar berkanun (KWSP, PERKESO, SIP, PCB, gaji minimum) TIDAK BOLEH di-hardcode.** Simpan dalam jadual berversi dengan `effective_from` / `effective_to`.
4. **Semua teks UI melalui fail terjemahan** (`lang/ms`, `lang/en`). Tiada string keras dalam Blade/PHP.
5. Wang disimpan sebagai **integer (sen)** atau `DECIMAL(12,2)` dengan kelas Money — jangan guna float.
6. Tulis test (Pest) untuk logik payroll, pengiraan cuti dan pengasingan tenant.
7. Selepas setiap fasa, kemas kini `README.md` dan `CHANGELOG.md`.

---

## 1. LATAR BELAKANG ORGANISASI

```
PPN (Ibu Pejabat Negeri)  ── melihat & menyelaras semua cawangan
 ├── PPK Kawasan A  ── pentadbir sendiri, staf sendiri, payroll sendiri
 ├── PPK Kawasan B
 ├── PPK Kawasan C
 └── ... (banyak cawangan)
```

- Setiap PPK ialah **entiti majikan berasingan** → setiap cawangan mempunyai No. Majikan KWSP, No. PERKESO, No. Majikan LHDN (E) dan logo sendiri.
- PPN sendiri juga boleh jadi "cawangan" (entiti) yang mempunyai staf & payroll sendiri.
- Staf boleh **bertukar antara cawangan**; sejarah perkhidmatan mesti dikekalkan.

### 1.1 Konteks Negeri: TERENGGANU
- Organisasi induk: **Pertubuhan Peladang Negeri Terengganu (PPNT)**.
- Cawangan: PPK di seluruh daerah Terengganu — Besut, Setiu, Kuala Nerus, Kuala Terengganu, Marang, Hulu Terengganu, Dungun, Kemaman.
- Medan `district` (daerah) pada cawangan untuk penapisan & laporan ikut daerah.
- **Hari rehat mingguan Terengganu: JUMAAT & SABTU** (hari bekerja Ahad–Khamis). Ini mesti menjadi tetapan lalai untuk pengiraan hari cuti, pro-rata gaji dan OT. Tetapan hari rehat boleh diubah per cawangan.
- Kalendar cuti umum: seed cuti kebangsaan + **cuti negeri Terengganu** (cth. Ulang Tahun Pertabalan Sultan Terengganu, Hari Keputeraan Sultan Terengganu, Hari Arafah) — tarikh disemak & diselenggara oleh Super Admin setiap tahun. Termasuk cuti umum ganti (jika cuti jatuh pada hari rehat).
- **[SAHKAN]** Senarai sebenar nama & kod PPK. Buat masa ini, seeder menggunakan **contoh** cawangan mengikut daerah (cth. `PPNT`, `PPK-BST`, `PPK-KTG`, `PPK-KMN`) — senarai sebenar akan diimport oleh Super Admin melalui UI/Excel.

---

## 2. TECH STACK

| Komponen | Pilihan |
|---|---|
| Framework | Laravel versi stabil terkini (12/13), PHP 8.3+ |
| Admin UI | **Filament** versi stabil terkini (v4/v5) — guna **Panel Tenancy** terbina dalam |
| Frontend | Livewire 3+, Alpine.js, Tailwind CSS |
| Database | MySQL 8 / MariaDB 10.6+ (atau PostgreSQL) |
| Role & Permission | `spatie/laravel-permission` + `bezhansalleh/filament-shield` |
| Audit Trail | `spatie/laravel-activitylog` |
| Fail/Dokumen | `spatie/laravel-medialibrary` |
| PDF (payslip, EA, surat) | `barryvdh/laravel-dompdf` (atau `spatie/laravel-pdf` jika Browsershot tersedia) |
| Excel import/export | `maatwebsite/excel` atau `openspout` |
| Queue | Database/Redis queue + Laravel Horizon (jika Redis) — untuk payroll pukal & emel payslip |
| Wang | `brick/money` atau value object sendiri (sen) |
| 2FA | Filament MFA / `pragmarx/google2fa` |
| Testing | Pest + Larastan (level 6+) + Laravel Pint |
| Backup | `spatie/laravel-backup` |

---

## 3. TEMA & REKA BENTUK UI

**Cadangan: Filament dengan tema tersuai "Peladang Green".**

- **Warna utama:** Hijau emerald `#15803D` (identiti pertanian/peladang)
- **Warna aksen:** Emas/kuning padi `#CA8A04`
- **Neutral:** Slate/Gray Tailwind
- **Status:** Success hijau, Warning amber, Danger merah, Info biru
- **Font:** `Inter` atau `Plus Jakarta Sans`
- **Dark mode:** Disokong (toggle)
- Sidebar boleh dilipat, kumpulan navigasi (Navigation Groups) mengikut modul
- Logo cawangan dipaparkan di topbar & dalam semua dokumen PDF
- Responsif (ESS staf mesti selesa di telefon)
- Halaman log masuk berjenama dengan imej latar sawah/ladang

Buat custom Filament theme (`php artisan make:filament-theme`) untuk override warna & font.

---

## 4. DWIBAHASA (BAHASA MELAYU & ENGLISH)

- Bahasa lalai: **Bahasa Melayu**. Pengguna boleh tukar ke English (language switcher di topbar), pilihan disimpan dalam `users.locale`.
- Semua label, menu, notifikasi, emel, validasi dan **dokumen PDF** (payslip, Borang EA, surat) mesti dwibahasa.
- Payslip boleh dicetak dalam format **dwibahasa serentak** (cth. "Gaji Pokok / Basic Salary").
- Format: tarikh `d/m/Y`, mata wang `RM 1,234.56`, zon waktu `Asia/Kuala_Lumpur`.
- Data rujukan (jenis cuti, elaun, jawatan) mempunyai medan `name_ms` dan `name_en` (atau guna `spatie/laravel-translatable`).

---

## 5. MULTI-CAWANGAN & PENGASINGAN DATA (KRITIKAL)

### 5.1 Model
- Jadual `branches` (cawangan): `type` (PPN/PPK), `code`, `name`, alamat, telefon, emel, logo, `epf_employer_no`, `socso_employer_no`, `lhdn_employer_no` (E), `hrdf_no` (pilihan), `district` (daerah), `state_code` (lalai `TRG`, untuk cuti umum negeri), `weekend_days` (lalai Jumaat & Sabtu), `is_active`.
- **Setiap** jadual data operasi mempunyai `branch_id` (staf, payroll, cuti, tuntutan, kehadiran, dokumen, dsb.).

### 5.2 Mekanisme
1. **Filament Tenancy**: `->tenant(Branch::class, slugAttribute: 'code')` — URL berbentuk `/admin/{branch}/...`.
2. **Trait `BelongsToBranch`** dengan Global Scope — supaya pengasingan juga berlaku di luar Filament (job, export, API, ESS).
3. **Policies** untuk setiap model menyemak `branch_id`.
4. Auto-isi `branch_id` semasa `creating` daripada tenant semasa — jangan percaya input borang.
5. Unique constraint di-scope per cawangan (cth. `unique(branch_id, staff_no)`). No. KP unik secara global (seorang staf = satu rekod orang, berbilang rekod perkhidmatan).
6. Pengguna peringkat PPN boleh **tukar cawangan** (tenant switcher) dan melihat **laporan konsolidasi** semua cawangan.

### 5.3 Test Wajib
- Pentadbir PPK A tidak boleh lihat/edit/export staf, gaji, cuti PPK B (melalui URL langsung, carian global, relation select, export, API).
- Staf hanya boleh lihat data diri sendiri dalam ESS.

---

## 6. PERANAN PENGGUNA (RBAC)

| Peranan | Skop | Kuasa utama |
|---|---|---|
| **Super Admin** | Semua | Konfigurasi sistem, kadar berkanun, cawangan, pengguna |
| **HR PPN (Negeri)** | Semua cawangan | Lihat semua, laporan konsolidasi, luluskan pertukaran antara cawangan, templat global |
| **Pentadbir Cawangan (PPK Admin)** | Cawangan sendiri | Daftar staf, urus elaun/potongan, cuti, jana payroll |
| **Pegawai Payroll Cawangan** | Cawangan sendiri | Sedia & semak payroll |
| **Pelulus / Pengurus Cawangan** | Cawangan sendiri | Luluskan payroll, cuti, tuntutan |
| **Penyelia / Ketua Unit** | Unit sendiri | Luluskan cuti & tuntutan peringkat pertama |
| **Staf (ESS)** | Diri sendiri | Lihat payslip, mohon cuti, tuntutan, kemas kini profil |
| **Auditor (read-only)** | Ditetapkan | Lihat sahaja + audit log |

- Permission granular (view/create/update/delete/approve/export) melalui Filament Shield.
- Pengasingan tugas: penyedia payroll ≠ pelulus payroll.
- Seorang pengguna boleh ada peranan berbeza di cawangan berbeza (pivot `branch_user` + role per tenant — guna `teams` feature spatie/permission dengan `team_id = branch_id`).

---

## 7. MODUL SISTEM

### 7.1 Konfigurasi Organisasi
- Cawangan (Seksyen 5.1)
- Jabatan / Bahagian / Unit (per cawangan)
- **Gred (PILIHAN, bukan wajib)**: skim gaji organisasi belum dimuktamadkan. Sediakan jadual `grades` yang ringkas (kod & nama sahaja; medan gaji min/maks/KGT nullable). Sistem MESTI berfungsi sepenuhnya **tanpa** gred — gaji ditentukan oleh medan **Gaji Pokok Semasa** pada setiap staf (lihat 7.3).
- **Jawatan**: nama (ms/en), gred (nullable), bilangan perjawatan diluluskan (untuk laporan kekosongan)
- **Taraf Jawatan**: Tetap, Percubaan, Kontrak, Sementara, Sambilan Harian, Pelatih / Latihan Industri, Pinjaman — boleh dikonfigurasi, dengan tetapan sama ada layak KWSP, cuti, elaun tertentu
- Kalendar Cuti Umum (kebangsaan + mengikut negeri)
- Waktu bekerja & hari rehat (untuk pengiraan OT dan cuti)
- Templat surat

### 7.2 Rekod Staf (Pengurusan Personel)
**Maklumat peribadi:** nama, No. KP (auto-terbitkan tarikh lahir & jantina dari No. KP), No. Pasport (bukan warganegara), jantina, bangsa, agama, status perkahwinan, warganegara, alamat tetap & surat-menyurat, telefon, emel, gambar.

**Keluarga & waris:** pasangan (bekerja/tidak — untuk pelepasan PCB), anak (umur, belajar, OKU — untuk pelepasan PCB), waris kecemasan.

**Perkhidmatan:** No. Staf (auto, format per cawangan), cawangan, jabatan/unit, jawatan, gred, taraf jawatan, tarikh lantikan, tarikh tamat percubaan, tarikh pengesahan, tarikh tamat kontrak, tarikh bersara (auto: umur 60, boleh ubah), penyelia, status (Aktif, Cuti Tanpa Gaji, Digantung, Tamat).

**Berkanun & bank:** No. KWSP, No. PERKESO, No. Cukai Pendapatan, kategori PCB, status zakat (amaun potongan bulanan), kadar KWSP pilihan pekerja (11% / lebih tinggi). Nama bank & no akaun disimpan sebagai **medan teks biasa (pilihan)** untuk paparan dalam payslip sahaja — tiada integrasi bank dalam skop semasa.

**Kelayakan:** pendidikan, sijil profesional, lesen memandu, pengalaman kerja, kemahiran.

**Dokumen:** salinan KP, sijil, surat tawaran, kontrak — muat naik dengan tarikh luput & amaran.

**Sejarah Perkhidmatan (timeline):** setiap peristiwa direkod sebagai `service_events`:
- Lantikan, Pengesahan Jawatan, Lanjutan Percubaan, Kenaikan Pangkat, Pemangkuan, Kenaikan Gaji Tahunan, Pertukaran Unit, **Pertukaran Cawangan**, Pembaharuan Kontrak, Tindakan Disiplin, Tamat Perkhidmatan (Bersara, Letak Jawatan, Tamat Kontrak, Dibuang Kerja, Meninggal Dunia).

**Aliran pertukaran cawangan:** PPK asal mohon → HR PPN lulus → rekod perkhidmatan baru di PPK baru, rekod lama diarkib (read-only, masih boleh dilihat HR PPN). Baki cuti & YTD gaji dibawa/diselesaikan mengikut tetapan.

**Penamatan:** checklist offboarding, notis, pengiraan gaji akhir (pro-rata, gantian cuti, potongan notis), surat pelepasan.

**Import pukal** staf dari Excel (dengan templat & laporan ralat validasi).

### 7.3 Gaji, Elaun & Potongan
- **Gaji Pokok Semasa** per staf — medan amaun RM yang dimasukkan terus oleh pentadbir cawangan (TIDAK bergantung kepada jadual gaji/gred). Setiap perubahan disimpan dalam `salary_histories` (amaun lama, amaun baru, tarikh kuat kuasa, sebab: Lantikan / Kenaikan Tahunan / Kenaikan Pangkat / Pelarasan / Lain-lain, catatan). Jadual gaji berasaskan gred boleh ditambah kemudian tanpa ubah struktur ini.
- **Jenis Elaun — DIBINA SENDIRI OLEH PENGGUNA:** senarai elaun sebenar belum diketahui, jadi sistem TIDAK boleh mengandaikan elaun tertentu dalam kod. Sediakan modul "Jenis Elaun" di mana HR PPN boleh mencipta elaun peringkat negeri (terpakai semua cawangan) dan Pentadbir Cawangan boleh mencipta elaun khusus cawangannya. Seeder hanya memasukkan beberapa **contoh** (cth. Elaun Perumahan, Elaun Sara Hidup, Elaun Jawatan, Elaun Telefon, Elaun Perjalanan Tetap) yang boleh dipadam/diubah. Setiap jenis ada tetapan:
  - Tetap bulanan / berubah / sekali bayar
  - Tertakluk KWSP? PERKESO? SIP? PCB? (flag berasingan)
  - Amaun tetap / peratus gaji pokok / formula
  - Kelayakan ikut gred / taraf jawatan
- **Jenis Potongan (konfigurasi):** Pinjaman Koperasi, Pinjaman Kenderaan/Komputer, Pendahuluan Gaji, Tabung Haji, ASB, Insurans, Zakat, Yuran Kesatuan, Potongan Cuti Tanpa Gaji, Lain-lain. Potongan pinjaman boleh ada **jumlah keseluruhan + ansuran + baki** (auto-tamat bila selesai).
- **Kerja Lebih Masa (OT):** ikut Akta Kerja 1955 — hari biasa 1.5x, hari rehat 2x, cuti umum 3x (kadar boleh konfigurasi; kelayakan ikut had gaji yang boleh dikonfigurasi).
- **Bonus, Insentif, Tunggakan (arrears)**, bayaran balik.
- **Kenaikan Gaji Tahunan pukal** ikut gred/prestasi.

### 7.4 Payroll (Enjin Gaji)
**Aliran kerja kitaran gaji (per cawangan, per bulan):**
```
Draf → Jana (Compute) → Semak → Diluluskan → Dikunci/Dibayar → (Pembetulan melalui pelarasan bulan berikutnya)
```
- Payroll dijana sebagai **queued job** (batch), dengan progress bar.
- Setelah dikunci: **snapshot tidak boleh diubah** (semua baris gaji, kadar & maklumat staf disimpan dalam `payroll_items` / `payroll_item_lines`).
- Pengiraan:
  - **Pro-rata** untuk staf baru masuk/tamat pertengahan bulan (kaedah konfigurasi: hari kalendar / hari bekerja / 26 hari)
  - Potongan **cuti tanpa gaji** & ketidakhadiran
  - OT & tuntutan yang telah diluluskan
  - **KWSP** — ikut Jadual Ketiga Akta KWSP (jadual julat gaji), kadar pekerja/majikan mengikut umur (bawah/atas 60), had gaji untuk kadar majikan, warganegara/PR/bukan warganegara
  - **PERKESO** — Akta Keselamatan Sosial Pekerja 1969: Kategori Pertama (Bencana Pekerjaan + Keilatan) & Kategori Kedua (umur 60+, majikan sahaja); ikut jadual caruman dan siling gaji semasa
  - **SIP / EIS** — Akta Sistem Insurans Pekerjaan 2017; ikut jadual & siling semasa; dikecualikan umur tertentu
  - **PCB / MTD** — Kaedah Pengiraan Berkomputer LHDN (formula rasmi), mengambil kira status kahwin, pasangan bekerja, bilangan anak, pelepasan TP1, maklumat majikan terdahulu TP3, zakat sebagai rebat, ganjaran/bonus (additional remuneration)
  - **HRDF/HRD Corp** (jika berkenaan, majikan sahaja)
  - Semakan **gaji minimum** (amaran jika di bawah kadar semasa)
- **Jadual kadar berkanun berversi** (`statutory_rate_tables` + baris julat) dengan `effective_from` — Super Admin boleh import jadual baharu tanpa ubah kod.
- **Senibina kod:** satu kelas per komponen (`EpfCalculator`, `SocsoCalculator`, `EisCalculator`, `PcbCalculator`, `OvertimeCalculator`, `ProrateCalculator`) di bawah `app/Services/Payroll`, setiap satu dengan unit test yang membandingkan hasil dengan contoh rasmi (jadual KWSP, kalkulator PCB LHDN).
- Laporan perbezaan (variance) berbanding bulan lepas sebelum kelulusan.
- **Off-cycle payroll** (bonus, gaji akhir, tunggakan).

### 7.5 Payslip & Dokumen Gaji
- **Payslip PDF** profesional dwibahasa: logo & alamat cawangan, maklumat staf (nama, No. Staf, No. KP bertopeng `XXXXXX-XX-1234`, jawatan, gred, No. KWSP/PERKESO/Cukai, bank), pendapatan, potongan, caruman majikan, gaji bersih (angka + perkataan), **YTD** (gaji kasar, KWSP, PCB, PERKESO, SIP), baki cuti (pilihan), nota.
- Cetak **individu** atau **pukal** (satu PDF digabung / ZIP) — saiz A4 atau A5.
- **Emel payslip** secara pukal (queued) — PDF dilindungi kata laluan (cth. 6 digit akhir No. KP).
- Staf muat turun payslip sendiri melalui ESS.
- **Penyata Pengesahan Gaji** (untuk pinjaman bank) auto-jana.

### 7.6 Laporan Berkanun & Fail Bank
- **KWSP:** Borang A / fail e-Caruman (format teks/CSV rasmi i-Akaun Majikan)
- **PERKESO & SIP:** Borang 8A / fail teks ASSIST PERKESO
- **LHDN:** CP39 / fail teks e-PCB, **Borang EA** tahunan per staf (PDF dwibahasa), **Borang E** ringkasan majikan, CP22 (staf baru), CP22A (tamat), CP8D
- **Senarai Bayaran Gaji (Excel/PDF)**: nama, No. KP, bank, no akaun, gaji bersih — untuk kegunaan manual pentadbir.
- **Fail Bank (IBG/GIRO) — DI LUAR SKOP SEMASA.** Jangan bina sekarang. Sediakan sahaja interface `BankExportFormat` kosong supaya boleh ditambah kemudian.
- **Jurnal Perakaunan** (GL export) per cawangan — fasa kemudian, **[SAHKAN]** sistem perakaunan yang digunakan.

### 7.7 Pengurusan Cuti
- **Jenis cuti (konfigurasi):** Cuti Tahunan, Cuti Sakit, Cuti Hospitalisasi, Cuti Bersalin (98 hari), Cuti Paterniti (7 hari), Cuti Kecemasan, Cuti Ehsan/Kematian, Cuti Haji/Umrah, Cuti Tanpa Gaji, Cuti Gantian, Cuti Kuarantin, Cuti Belajar — dengan tetapan:
  - Kelayakan ikut taraf jawatan, gred & **tempoh perkhidmatan** (minimum Akta Kerja 1955 sebagai asas; organisasi boleh beri lebih)
  - Jantina, agama (cth. haji), had seumur perkhidmatan
  - Berbayar / tidak berbayar (link ke payroll)
  - Perlu dokumen sokongan (MC)
  - Separuh hari dibenarkan
  - Bawa ke hadapan (carry forward) & had maksimum, tarikh luput
  - Pro-rata untuk staf baru
- **Aliran kelulusan** pelbagai peringkat (Penyelia → Pengurus), boleh tetapkan pemangku pelulus.
- Kiraan hari mengecualikan hari rehat (**lalai Terengganu: Jumaat & Sabtu**) & **cuti umum negeri** cawangan.
- Kalendar cuti cawangan/unit (siapa bercuti), elak pertindihan kritikal.
- Baki cuti masa nyata; proses tutup tahun (carry forward, luput, gantian cuti tunai semasa tamat perkhidmatan).
- Pelarasan baki manual dengan sebab (diaudit).

### 7.8 Kehadiran (Fasa kemudian)
- Clock-in/out melalui web/telefon dengan **geofence** lokasi cawangan + swafoto (pilihan)
- Import dari mesin biometrik (CSV/ZKTeco)
- Laporan lewat, pulang awal, tidak hadir → link ke potongan gaji & OT
- Permohonan OT & kelulusan

### 7.9 Tuntutan (Claims)
- Jenis: Perjalanan/Mileage (kadar per km berperingkat), Makan, Penginapan, Perubatan (had tahunan), Lain-lain
- Muat naik resit, kelulusan berperingkat, masuk ke payroll bulan berikutnya atau bayar berasingan
- Baki had tuntutan tahunan

### 7.10 Prestasi (Fasa kemudian)
- Penilaian tahunan (LNPT/KPI): sasaran awal tahun, kajian pertengahan tahun, penilaian akhir oleh PPP/PPK (Pegawai Penilai Pertama/Kedua)
- Markah → cadangan kenaikan gaji/bonus

### 7.11 Latihan & Pembangunan
- Rekod kursus dihadiri, jam latihan setahun, sijil, kos

### 7.12 Disiplin
- Rekod aduan, surat tunjuk sebab, surat amaran, tindakan, rayuan — akses terhad

### 7.13 Surat & Templat
- Templat dengan placeholder (`{{nama}}`, `{{jawatan}}`, `{{gaji}}`...) dwibahasa: Surat Tawaran, Pengesahan Jawatan, Kenaikan Pangkat, Pertukaran, Kenaikan Gaji, Penamatan, Pengesahan Gaji/Majikan
- Jana PDF dengan kepala surat cawangan, no. rujukan auto, simpan dalam fail staf

### 7.14 Portal Layan Diri Staf (ESS)
- Panel Filament berasingan (`/staf`) atau Livewire mobile-friendly
- Dashboard: baki cuti, payslip terkini, permohonan tertunda
- Lihat & muat turun payslip, Borang EA
- Mohon cuti, tuntutan, OT; jejak status
- Kemas kini maklumat peribadi (alamat, telefon, bank, waris, anak) → **perlu kelulusan pentadbir**
- Isi Borang TP1 (pelepasan cukai) untuk PCB
- Untuk penyelia: peti kelulusan

### 7.15 Dashboard & Laporan
**Dashboard Cawangan:** bilangan staf ikut taraf jawatan/jabatan/jantina, kos gaji bulan ini vs lepas, staf bercuti hari ini, permohonan tertunda, **amaran**: kontrak tamat (90/60/30 hari), percubaan tamat/pengesahan jawatan, bersara dalam 6 bulan, dokumen luput, hari jadi.

**Dashboard PPN (konsolidasi):** semua perkara di atas merentas cawangan + perbandingan antara cawangan, kos gaji keseluruhan negeri, perjawatan vs kekosongan.

**Laporan (export Excel/PDF):** senarai staf, perjawatan & kekosongan, demografi (umur, bangsa, jantina, gred), pergerakan staf (masuk/keluar/turnover), ringkasan gaji, caruman berkanun, baki cuti, penggunaan cuti, tuntutan, sejarah perkhidmatan individu (Buku Perkhidmatan), staf akan bersara.

### 7.16 Notifikasi
- In-app (Filament database notifications) + Emel; WhatsApp/SMS sebagai pilihan (interface boleh dipasang)
- Peristiwa: permohonan baru, kelulusan/penolakan, payslip tersedia, amaran kontrak/pengesahan, payroll menunggu kelulusan

---

## 8. KESELAMATAN, AUDIT & PDPA

- Akta Perlindungan Data Peribadi 2010 (PDPA): **encrypt** medan sensitif (No. KP, no akaun bank, no cukai) menggunakan Laravel encrypted casts; simpan juga hash No. KP untuk carian.
- Paparan No. KP & akaun bank **bertopeng** kecuali untuk peranan berkuasa.
- **Audit trail** penuh: siapa ubah apa, nilai lama & baru (terutama gaji, elaun, akaun bank, kelulusan payroll).
- 2FA wajib untuk Super Admin, HR PPN & Pentadbir Cawangan.
- Polisi kata laluan, had cubaan log masuk, auto-logout tidak aktif, log sesi.
- Fail muat naik disimpan di disk private; akses melalui signed URL + policy.
- Backup harian automatik (DB + fail) dengan retensi.
- Soft delete untuk rekod penting; tiada hard delete untuk data gaji yang dikunci.

---

## 9. CADANGAN SKEMA PANGKALAN DATA (RINGKAS)

```
branches, departments, units
grades, salary_schemes, positions, employment_types
users, branch_user, roles, permissions (spatie, team_id = branch_id)
employees (orang), employments (rekod perkhidmatan per cawangan)
employee_spouses, employee_children, employee_emergency_contacts
employee_educations, employee_experiences, employee_documents
service_events
salary_histories
allowance_types, deduction_types, employee_allowances, employee_deductions, loans
statutory_rate_tables, statutory_rate_rows
payroll_periods, payroll_runs, payroll_items, payroll_item_lines
overtime_requests, attendance_logs
leave_types, leave_policies, leave_entitlements, leave_balances, leave_applications, leave_approvals
public_holidays (state_code)
claim_types, claims, claim_items
appraisals, trainings, disciplinary_cases
letter_templates, generated_letters
bank_export_formats
activity_log, notifications, settings
```

Semua jadual operasi: `branch_id`, `created_by`, `updated_by`, timestamps, soft deletes di mana sesuai.

---

## 10. KONVENSYEN KOD

- Struktur: `app/Models`, `app/Services/{Payroll,Leave,Statutory}`, `app/Actions`, `app/Filament/{Admin,Staff}/Resources`, `app/Exports/{Bank,Statutory}`, `app/Policies`, `app/Enums`.
- Guna **PHP Enums** untuk status (PayrollStatus, LeaveStatus, EmploymentStatus, EmploymentType).
- Logik bisnes dalam Service/Action class — bukan dalam Filament Resource atau Controller.
- Database transaction untuk operasi payroll & kelulusan.
- Seeder demo: PPNT + 3 contoh PPK Terengganu, 30 staf pelbagai taraf jawatan (dengan gaji pokok semasa rawak yang munasabah, tanpa gred), contoh jenis elaun/potongan/cuti, cuti umum kebangsaan + Terengganu, jadual kadar berkanun semasa, pengguna demo untuk setiap peranan.
- Pint + Larastan bersih sebelum setiap commit; CI GitHub Actions (pilihan).

---

## 11. KRITERIA PENERIMAAN UTAMA

1. Pentadbir PPK hanya melihat data cawangannya (disahkan oleh test automatik).
2. HR PPN boleh melihat semua cawangan & laporan konsolidasi.
3. Payroll bulanan untuk 1 cawangan (≥100 staf) dijana dalam < 1 minit melalui queue.
4. Pengiraan KWSP, PERKESO, SIP, PCB sepadan dengan jadual/kalkulator rasmi untuk sekurang-kurangnya 15 kes ujian.
5. Payslip PDF dwibahasa boleh dicetak individu & pukal, dan dimuat turun staf melalui ESS.
6. Borang EA, fail KWSP, PERKESO/SIP, CP39 dan senarai bayaran gaji boleh dijana.
7. Permohonan cuti → kelulusan → baki dikemas kini → cuti tanpa gaji ditolak dalam payroll.
8. Semua UI boleh ditukar BM ↔ EN tanpa string tertinggal.
9. Setiap perubahan gaji/elaun/akaun bank direkod dalam audit log.

---

## 12. PELAN FASA PEMBANGUNAN

| Fasa | Skop | Hasil |
|---|---|---|
| **1. Asas** | Setup Laravel + Filament, tema Peladang Green, i18n BM/EN, auth + 2FA, cawangan & tenancy, RBAC, audit log, settings | Log masuk, tukar bahasa, tukar cawangan, test pengasingan lulus |
| **2. Organisasi & Staf** | Jabatan/unit, gred, jawatan, taraf jawatan, rekod staf penuh, dokumen, sejarah perkhidmatan, import Excel, pertukaran cawangan | Pentadbir boleh daftar & urus staf |
| **3. Cuti** | Jenis & polisi cuti, cuti umum negeri, permohonan & kelulusan, baki, kalendar, tutup tahun | Aliran cuti penuh |
| **4. Gaji & Payroll** | Elaun, potongan, pinjaman, OT, jadual berkanun, enjin payroll, aliran kelulusan, kunci | Payroll bulanan berfungsi |
| **5. Payslip & Laporan Berkanun** | Payslip PDF, cetak pukal, emel, ESS payslip, KWSP/PERKESO/SIP/CP39/EA/Borang E, senarai bayaran gaji | Output gaji lengkap |
| **6. ESS** | Portal staf penuh, kelulusan penyelia, TP1, kemas kini profil | Staf layan diri |
| **7. Tuntutan, Kehadiran, Surat** | Claims, attendance + geofence, templat surat | Modul tambahan |
| **8. Prestasi, Latihan, Disiplin** | Appraisal, latihan, disiplin | Modul HR lanjutan |
| **9. Dashboard, Laporan & Pengukuhan** | Dashboard cawangan & PPN, semua laporan, optimasi, backup, dokumentasi pengguna (BM/EN), UAT | Sedia untuk produksi |

---

## 13. KEPUTUSAN SEMASA & PERKARA TERBUKA

### Sudah diputuskan
| Perkara | Keputusan |
|---|---|
| Negeri | **Terengganu** (PPNT + PPK seluruh daerah) |
| Hari rehat | Jumaat & Sabtu (lalai, boleh ubah per cawangan) |
| Skim gaji | Belum ada — guna medan **Gaji Pokok Semasa** per staf; gred pilihan sahaja |
| Elaun | Belum ditetapkan — modul **Jenis Elaun** dikonfigurasi sendiri oleh pengguna; seeder hanya contoh |
| Integrasi bank | **Di luar skop semasa** — hanya simpan nama bank/no akaun (pilihan) & senarai bayaran gaji Excel/PDF |

### Masih terbuka **[SAHKAN]** — tidak menghalang Fasa 1–3
1. Senarai sebenar nama & kod PPK, serta anggaran jumlah staf.
2. Polisi cuti organisasi (sementara itu guna minimum Akta Kerja 1955 sebagai lalai).
3. Adakah HRDF terpakai?
4. Hosting: cloud (VPS) atau server dalaman PPNT? Domain?
5. Sistem perakaunan sedia ada (untuk GL export kemudian)?
6. Adakah kehadiran (clock-in) diperlukan dalam fasa awal?
7. Data sedia ada (Excel/sistem lama) yang perlu dipindahkan?
