# Panduan Deploy HRPPN di Railway + Supabase Free

Panduan ini menala HRPPN supaya berjalan dalam **1 kontena ringan sahaja** di Railway berserta **App Sleeping (`sleepApplication = true`)** dan menyambung ke **Supabase PostgreSQL Free (\$0 / had 500 MB)** tanpa worker/cron tambahan.

---

## Langkah 1: Sediakan Pangkalan Data di Supabase Free
1. Daftar / log masuk [Supabase](https://supabase.com/) -> **New Project** (pilih Organization & rantau **Singapore `ap-southeast-1`** untuk kelajuan terbaik ke Malaysia).
2. Tetapkan kata laluan pangkalan data yang kuat dan simpan.
3. Setelah projek sedia, klik butang **Connect** di bahagian atas -> pilih tab **Session pooler** (PENTING: pilih *Session pooler* port **`5432`**, bukan *Direct connection* `db.*.supabase.co` kerana sambungan terus percuma ialah IPv6-only).
4. Salin nilai berikut:
   - `Host` (contoh: `aws-0-ap-southeast-1.pooler.supabase.com`)
   - `Port`: `5432`
   - `Database`: `postgres`
   - `User`: `postgres.<project_ref>`

---

## Langkah 2: Push Kod ke GitHub & Deploy ke Railway
1. Pastikan repo ini sudah di-`push` ke GitHub (public atau private).
2. Log masuk [Railway](https://railway.com/) menggunakan GitHub -> **New Project -> Deploy from GitHub repo** -> pilih repo `hrppn`.
3. Railway akan membaca [railway.toml](railway.toml) dan membina [Dockerfile](Dockerfile) secara automatik *(tiada servis Postgres atau Redis tambahan diperlukan di Railway!)*.
4. Pergi ke **Settings -> Networking -> Generate Domain** untuk dapatkan URL `.up.railway.app` anda (contoh: `https://hrppn-production.up.railway.app`).

---

## Langkah 3: Masukkan Pembolehubah (*Variables*) di Railway
Di tab **Variables -> Raw Editor**, tampal kandungan daripada [.env.railway.example](.env.railway.example) dan kemas kini 5 nilai wajib ini:
- `APP_KEY`: Jana di terminal PC anda dengan `php artisan key:generate --show` (contoh: `base64:...`).
- `APP_URL`: URL `.up.railway.app` daripada Langkah 2 (mula dengan `https://`).
- `DB_HOST`: Host Session pooler daripada Langkah 1.
- `DB_USERNAME`: `postgres.<project_ref>` daripada Langkah 1.
- `DB_PASSWORD`: Kata laluan DB Supabase anda.

Klik **Deploy / Redeploy**. Pada boot pertama (~1–3 minit), kontena akan menjalankan migrasi dan memasukkan **100 staf PPN + 9 staf PPK** secara automatik ke Supabase.

---

## Langkah 4: Pastikan Kos Railway & Supabase Kekal Minimum
1. **App Sleeping sudah aktif** menerusi `sleepApplication = true` dalam [railway.toml](railway.toml). Selepas ~10 minit tiada trafik, Railway menidurkan kontena (**\$0 caj RAM/CPU** semasa tidur).
2. **Jangan pasang pemantau ping luar** (seperti UptimeRobot setiap 5 minit) ke URL Railway kerana ia menghalang Railway daripada tidur.
3. **Pada hari/minggu demo penting:** Jika mahu 0 saat *cold start*, buka Railway **Settings -> Enable Serverless (App Sleeping)** dan matikan buat sementara waktu, kemudian hidupkan semula selepas sesi demo selesai.
4. **Muat naik fail sementara fasa demo:** Untuk fasa demo, `FILESYSTEM_DISK=local` sudah mencukupi; cuma ingat fail baru yang dimuat naik ke disk tempatan akan hilang jika anda *redeploy* di Railway (rekod di Supabase kekal selamat).
5. **Elak Supabase *Auto-Pause* 7 Hari:** Selagi anda/klien buka sistem sekurang-kurangnya sekali dalam 6 hari, Supabase kekal aktif. Untuk backup DB percuma, jalankan skrip `pg_dump` dari Synology NAS anda seperti dalam [DEPLOY_SYNOLOGY.md](DEPLOY_SYNOLOGY.md).
