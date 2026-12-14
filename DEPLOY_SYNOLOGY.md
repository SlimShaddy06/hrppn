# Panduan Hos HRPPN di Synology NAS (\$0 / Bulan)

Anda boleh memilih antara dua mod di Synology Container Manager:
- **Mod 1 (Pilihan Anda — Paling Ringan & Bersedia ke Cloud):** Aplikasi di **Synology** + Pangkalan Data di **Supabase Free (\$0)** menggunakan `docker-compose.synology-supabase.yml` + `.env.synology-supabase.example`.
- **Mod 2 (100% Tempatan):** Aplikasi + PostgreSQL kedua-duanya di **Synology** menggunakan `docker-compose.synology.yml` + `.env.synology.example`.

---

## Prasyarat
- Synology DSM dengan pakej **Container Manager** (dipasang daripada *Synology Package Center*).
- *(Jika guna Mod 1 Supabase)* Projek **Supabase Free** (pilih rantau terdekat seperti **Singapore `ap-southeast-1`**).

---

## Langkah 1: Sediakan Folder di Synology
1. Buka **File Station** di DSM.
2. Di dalam folder kongsi `docker`, cipta folder baru: `/docker/hrppn`.
3. Muat naik keseluruhan kod projek `hrppn` ini ke `/volume1/docker/hrppn`.
4. Cipta folder storan fail (dokumen staf, sijil cuti, resit, surat PDF):
   - `/volume1/docker/hrppn/data/storage/app`
   - `/volume1/docker/hrppn/data/storage/logs`
   - *(Mod 2 sahaja)* `/volume1/docker/hrppn/data/postgres`

---

## Langkah 2: Sediakan Fail `.env` (Untuk Synology + Supabase)
1. Salin **`.env.synology-supabase.example`** kepada **`.env`** di `/volume1/docker/hrppn/.env`.
2. Buka **Supabase Dashboard** projek anda -> klik **Connect** -> tab **Session pooler** (PENTING: guna **Session pooler** port **`5432`**, bukan sambungan terus `db.*.supabase.co` kerana sambungan terus percuma hanya IPv6 dan bukan port `6543` supaya migrasi Laravel berjalan lancar):
   - `DB_HOST`: contoh `aws-0-ap-southeast-1.pooler.supabase.com`
   - `DB_PORT`: `5432`
   - `DB_DATABASE`: `postgres`
   - `DB_USERNAME`: `postgres.<project_ref>`
   - `DB_PASSWORD`: kata laluan pangkalan data Supabase anda
   - `DB_SSLMODE`: `require`
3. Tetapkan juga dalam `.env`:
   - `APP_URL`: contoh `http://192.168.1.50:8080` (LAN) atau `https://hr.domainanda.com` (jika guna Cloudflare Tunnel / Reverse Proxy).
   - `APP_KEY`: jana kunci Laravel baharu di terminal komputer anda dengan:
     ```sh
     php artisan key:generate --show
     ```

> **Kelebihan mod ini:** `SESSION_DRIVER=file`, `CACHE_STORE=file`, dan `QUEUE_CONNECTION=sync` dijalankan terus di Synology, manakala dokumen/PDF disimpan di RAID Synology — jadi pangkalan data Supabase hanya menyimpan data HR sebenar (~5–10 MB setahun daripada had 500 MB!).

---

## Langkah 3: Bina & Jalankan di Container Manager
1. Buka **Container Manager** -> **Project** -> **Create**.
2. Tetapkan:
   - **Project Name**: `hrppn`
   - **Path**: `/docker/hrppn`
   - **Source**: Pilih *Use existing docker-compose* -> pilih **`docker-compose.synology-supabase.yml`** (atau `docker-compose.synology.yml` untuk Mod 2).
   - *(Jika Container Manager tidak nampak nama fail selain `compose.yaml` / `docker-compose.yml`, salin `docker-compose.synology-supabase.yml` menjadi `docker-compose.yml`).*
3. Klik **Next** dan **Done**. Binaan kali pertama mengambil masa ~3–5 minit; ia akan membina PHP 8.4 + aset Filament, menyambung ke Supabase, menjalankan `migrate`, dan mengisi data awal (`100` staf PPN + `3` staf setiap PPK) secara automatik.
4. Uji akses melalui pelayar: `http://<IP-SYNOLOGY>:8080/admin`

---

## Langkah 4: Akses Dari Luar (Pilih Salah Satu)

### Cara A (Paling Selamat & Percuma): Cloudflare Tunnel
- Tidak perlu buka port 80/443 pada router Unifi/Maxis anda.
- Cipta tunnel di [Cloudflare Zero Trust](https://one.dash.cloudflare.com/) -> *Networks* -> *Tunnels* -> *Docker*.
- Arahkan *Public Hostname* (contoh `hr.domainanda.com`) ke **`http://hrppn-app:8080`**.
- Buang tanda komen (`#`) pada bahagian `cloudflared:` dalam `docker-compose.synology-supabase.yml`, masukkan `TUNNEL_TOKEN` ke dalam `.env`, dan *Build/Start* semula projek.
- Kemas kini `APP_URL=https://hr.domainanda.com` dan tambah `SESSION_SECURE_COOKIE=true` dalam `.env`.

### Cara B: Synology DSM Reverse Proxy
- Di DSM: **Control Panel -> Login Portal -> Advanced -> Reverse Proxy -> Create**:
  - **Source**: `HTTPS`, Hostname `hr.domainanda.com` (atau `*.synology.me`), Port `443`
  - **Destination**: `HTTP`, Hostname `localhost`, Port `8080`
- Aktifkan sijil SSL Let's Encrypt di **Control Panel -> Security -> Certificate**.

---

## Langkah 5: Penjagaan Supabase Free & Backup Automatik di Synology
1. **Elak Supabase Auto-Pause (7 Hari Tidak Aktif)**:
   - Di DSM **Control Panel -> Task Scheduler -> Create -> Scheduled Task -> User-defined script** (set jalan **setiap 3 hari sekali** sebagai `root`):
     ```sh
     docker exec hrppn-app php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); \Illuminate\Support\Facades\DB::select("SELECT 1");'
     ```
2. **Backup Harian DB Supabase ke Synology** (penting kerana Supabase Free tiada backup automatik; jalan setiap malam jam 2:00 pagi sebagai `root` — ganti pembolehubah sambungan Supabase anda):
   ```sh
   mkdir -p /volume1/docker/hrppn/data/backups
   docker run --rm -e PGPASSWORD="YOUR_SUPABASE_DB_PASSWORD" -e PGSSLMODE="require" postgres:16-alpine \
     pg_dump -h aws-0-ap-southeast-1.pooler.supabase.com -p 5432 -U postgres.YOUR_PROJECT_REF -d postgres \
     | gzip > /volume1/docker/hrppn/data/backups/hrppn_supabase_$(date +\%Y-\%m-\%d).sql.gz
   find /volume1/docker/hrppn/data/backups -type f -name "*.sql.gz" -mtime +30 -delete
   ```
3. **Backup Fail & Dokumen**: Gunakan **Hyper Backup** di DSM untuk menyandarkan folder `/volume1/docker/hrppn/data/storage`.
4. **Pembersihan Log Audit Bulanan** (pilihan dalam Task Scheduler sebulan sekali):
   ```sh
   docker exec hrppn-app php artisan activitylog:clean
   ```
