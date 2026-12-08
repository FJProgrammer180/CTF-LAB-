# CyberLab V4 — Workstation CTF dengan Database, Registrasi, dan Autentikasi Nyata

CyberLab adalah *cybersecurity & CTF workstation* bergaya terminal dengan 12 challenge
(crypto, web, forensics, reverse engineering, misc), dashboard progres, panel admin,
dan sekarang **backend PHP 8.2+ + database nyata** — MySQL/MariaDB (default) maupun
**PostgreSQL/Supabase** (lihat [bagian 15](#15-deploy-ke-supabase--vercel)).

Semua angka pada dashboard (XP, poin, level, challenge selesai, achievement) diambil dari
query database. Tidak ada data palsu, tidak ada login tiruan, tidak ada `localStorage`
sebagai sumber kebenaran.

> **Status implementasi.** Seluruh aplikasi pada repositori ini ditulis dari nol pada
> branch `arena/707f9f6c-ctf-lab` (commit awal repositori hanya berisi `LICENSE`).
> Hasil verifikasi nyata ada di bagian [Status verifikasi](#status-verifikasi).

---

## 1. Fitur

| Area | Yang tersedia |
| --- | --- |
| Autentikasi | Registrasi, login username **atau** email, logout, throttling login, sesi server-side, rotasi session id |
| Keamanan | Password `PASSWORD_DEFAULT` (bcrypt), CSRF token di semua form & API, prepared statement, escape output, otorisasi server-side |
| Progress CTF | Submit flag diverifikasi server (SHA-256 + `hash_equals`), hadiah sekali saja, transaksi database, achievement otomatis |
| Dashboard | XP, poin, level, challenge selesai, achievement, aktivitas terakhir, progres per kategori — semuanya dari database |
| Profil | Nama tampilan, bio, avatar (maskot), tema, bahasa, reduced motion, ganti password (verifikasi password lama) |
| Admin | Panel admin dengan statistik, daftar pengguna, pencarian, ubah role, aktif/nonaktifkan akun; role diverifikasi dari database |
| Migrasi | Impor progres `localStorage` lama secara opt-in, divalidasi terhadap dataset asli, hadiah dihitung ulang server |
| Terminal | Simulator shell (`help`, `stats`, `challenges`, `submit`, `hint`, ...) yang memanggil API nyata |

Tampilan, animasi tab, kartu challenge, dan terminal simulator tetap mempertahankan desain
CyberLab (dark theme, aksen neon, grid, glider tab).

---

## 2. Struktur repositori

```
.
├── app/
│   ├── Auth/Auth.php                  # sesi + revalidasi user dari database
│   ├── Data/                          # dataset challenge, kategori, achievement
│   ├── Middleware/Guard.php           # requireAuth / requireAdmin / requireCsrf / requirePost
│   ├── Repositories/                  # akses SQL (prepared statement)
│   ├── Services/                      # logika bisnis (registrasi, login, challenge, admin, ...)
│   ├── Support/                       # Env, Config, Database, Logger, SessionManager, Csrf,
│   │                                  # Validator, PasswordPolicy, UsernamePolicy, RateLimiter,
│   │                                  # SchemaTool, helpers.php, HttpException
│   └── Views/                         # layout + halaman (auth, dashboard, profil, admin, error)
├── bin/
│   ├── create-admin.php               # membuat/menaikkan administrator (khusus CLI)
│   └── build-migration.php            # regenerasi database/migrations/001_initial_schema.sql
├── config/
│   ├── app.php                        # nama app, sesi, keamanan, logging
│   └── database.php                   # konfigurasi PDO dari environment variable
├── database/
│   ├── schema.sql                     # SUMBER KEBENARAN skema (CREATE DATABASE + 10 tabel)
│   └── migrations/001_initial_schema.sql
├── public/                            # document root (hanya ini yang boleh diakses web)
│   ├── index.php login.php register.php logout.php profile.php 404.php
│   ├── admin/index.php
│   ├── api/{submit-flag,hint,import-local,state}.php
│   ├── .htaccess robots.txt           # pengamanan Apache + noindex
│   └── assets/{css,js}/
├── storage/{logs,sessions,cache}/      # runtime (di luar document root)
├── tests/                             # test suite tanpa framework (bisa dijalankan tanpa Composer)
│   ├── run.php  bootstrap.php  TestCase.php  cases/*.php
└── tools/                             # serve.php, hash-flag.php
```

---

## 3. Kebutuhan

- **PHP 8.2+** dengan ekstensi `pdo_mysql` **atau** `pdo_pgsql`, plus `mbstring`,
  `openssl`, `json`, `session`
- **MySQL 8.0+** / **MariaDB 10.4+** (default) **atau** **PostgreSQL 14+** (Supabase, Neon, RDS)
- Web server: Apache/nginx + PHP-FPM (produksi) atau `php -S` (pengembangan)

Cek versi:

```bash
php -v
php -m | grep -E 'pdo_mysql|mbstring|openssl'
mysql --version
```

Pada Debian/Ubuntu:

```bash
sudo apt update
sudo apt install php php-cli php-mysql php-mbstring php-xml mysql-server
```

---

## 4. Membuat database

### 4.1 Cara A — phpMyAdmin

1. Buka phpMyAdmin → tab **SQL**.
2. Salin seluruh isi `database/schema.sql`, klik **Go**.
3. Skrip membuat database `cyberlab_db` beserta 11 tabel.

Atau lewat tab **Import** → pilih `database/schema.sql` → **Go**.

### 4.2 Cara B — CLI

```bash
# dari akar repositori
mysql -u root -p < database/schema.sql

# verifikasi
mysql -u root -p -e "SHOW TABLES FROM cyberlab_db;"
```

Keluaran yang diharapkan (11 tabel):

```
activity_events  challenge_submissions  local_progress_imports  login_attempts
schema_migrations  sessions  user_achievements  user_profiles  user_progress
user_settings  users
```

### 4.3 Membuat user database aplikasi

Jangan pakai `root` untuk aplikasi:

```sql
CREATE USER 'cyberlab'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_KUAT';
GRANT SELECT, INSERT, UPDATE, DELETE ON cyberlab_db.* TO 'cyberlab'@'localhost';
FLUSH PRIVILEGES;
```

> Jika aplikasi dan MySQL berbeda host, ganti `localhost` menjadi host yang sesuai
> (mis. `'cyberlab'@'10.0.0.%'`).

### 4.4 Alternatif: memakai berkas migrasi

Untuk database yang **sudah dibuat** (mis. dari panel hosting):

```bash
mysql -u cyberlab -p cyberlab_db < database/migrations/001_initial_schema.sql
```

Berkas migrasi dihasilkan otomatis dari `schema.sql`:

```bash
php bin/build-migration.php
```

### 4.5 PostgreSQL / Supabase

Skema PostgreSQL setara dengan versi MySQL (11 tabel, unique key yang sama, FK
`ON DELETE CASCADE`, kolom `updated_at` otomatis lewat trigger):

```bash
# Postgres lokal maupun Supabase: impor skema (tanpa CREATE DATABASE/USE)
psql "$DATABASE_URL" -f database/schema.pgsql.sql
```

Bila tabel diletakkan di schema khusus (mis. berbagi satu proyek Supabase):

```sql
CREATE SCHEMA IF NOT EXISTS cyberlab;
SET search_path TO cyberlab, public;
-- lalu jalankan isi database/schema.pgsql.sql
```

Arahkan aplikasi lewat `.env`:

```dotenv
DB_DRIVER=pgsql
DB_HOST=db.<project-ref>.supabase.co
DB_PORT=5432
DB_NAME=postgres
DB_USER=postgres
DB_PASSWORD=GANTI_PASSWORD_KUAT
DB_SSLMODE=require
DB_SCHEMA=cyberlab          # kosongkan bila memakai schema public
```

Verifikasi:

```sql
SELECT table_name FROM information_schema.tables
WHERE table_schema = 'cyberlab' ORDER BY 1;  -- 11 baris
```

Berkas migrasi Postgres (`database/migrations/001_initial_schema.pgsql.sql`)
dihasilkan otomatis bersama versi MySQL:

```bash
php bin/build-migration.php   # menulis kedua berkas migrasi
```

---

## 5. Konfigurasi environment

```bash
cp .env.example .env
```

Sunting `.env`:

```dotenv
APP_NAME="CyberLab"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://lab.contoh.id
APP_TIMEZONE=Asia/Jakarta

DB_DRIVER=mysql                 # mysql (default) atau pgsql (Supabase/Neon)
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=cyberlab_db
DB_USER=cyberlab
DB_PASSWORD=GANTI_PASSWORD_KUAT
DB_CHARSET=utf8mb4
# DB_SSLMODE=require            # khusus Postgres/Supabase
# DB_SCHEMA=cyberlab            # khusus Postgres, bila tabel bukan di public

SESSION_DRIVER=file             # database untuk serverless/multi-instance
SESSION_SECURE_COOKIE=true      # wajib true bila memakai HTTPS
SESSION_NAME=cyberlab_session
SESSION_IDLE_TIMEOUT=7200
SESSION_ABSOLUTE_TIMEOUT=43200

LOGIN_MAX_ATTEMPTS=5
LOGIN_WINDOW_SECONDS=900
LOGIN_LOCKOUT_SECONDS=900
```

Penting:

- `.env` **tidak** masuk git (lihat `.gitignore`); hanya `.env.example` yang di-commit.
- Kredensial tidak pernah ditampilkan di UI maupun pesan error. Jika koneksi gagal,
  pengguna melihat pesan generik; detailnya masuk `storage/logs/app.log`.
- Nilai dari environment proses (systemd/Docker) **menang** atas isi `.env`.

---

## 6. Menjalankan aplikasi

### 6.1 Pengembangan (server bawaan PHP)

```bash
php tools/serve.php 8000
# atau langsung:
php -S 127.0.0.1:8000 -t public
```

Buka <http://127.0.0.1:8000/register.php>.

### 6.2 Produksi (Apache)

Document root **harus** diarahkan ke `public/`, bukan akar repositori:

```apache
<VirtualHost *:443>
    ServerName lab.contoh.id
    DocumentRoot /var/www/cyberlab/public

    <Directory /var/www/cyberlab/public>
        AllowOverride All
        Require all granted
    </Directory>

    SSLEngine on
    SSLCertificateFile      /etc/letsencrypt/live/lab.contoh.id/fullchain.pem
    SSLCertificateKeyFile   /etc/letsencrypt/live/lab.contoh.id/privkey.pem

    ErrorLog  ${APACHE_LOG_DIR}/cyberlab-error.log
    CustomLog ${APACHE_LOG_DIR}/cyberlab-access.log combined
</VirtualHost>
```

### 6.3 Produksi (nginx + PHP-FPM)

```nginx
server {
    listen 443 ssl http2;
    server_name lab.contoh.id;
    root /var/www/cyberlab/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/lab.contoh.id/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/lab.contoh.id/privkey.pem;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.(env|git) { deny all; }
}
```

Pastikan folder `storage/logs` dan `storage/sessions` dapat ditulis oleh user PHP:

```bash
sudo chown -R www-data:www-data storage
sudo chmod -R 775 storage
```

---

## 7. Mendaftarkan pengguna pertama

1. Buka `/register.php`.
2. Isi username (3–24 karakter, huruf/angka/underscore, tidak boleh diawali angka,
   bukan kata terlarang seperti `admin`), email, password (minimal 10 karakter,
   minimal 3 dari 4 kelas karakter, tidak memuat username/email, bukan pola umum),
   konfirmasi, lalu setujui syarat.
3. Setelah berhasil Anda diarahkan ke `/login.php` dengan pesan sukses.
4. Login → langsung masuk workstation di `/`.

Registrasi **selalu** membuat role `user`. Tidak ada satu pun jalur web yang bisa
memberi role admin.

### 7.1 Membuat administrator pertama (wajib lewat CLI)

```bash
# akun baru sebagai admin
php bin/create-admin.php --create --username=rootsec --email=rootsec@contoh.id

# atau menaikkan akun yang sudah terdaftar
php bin/create-admin.php --promote --username=n0va
```

- Password diminta lewat prompt tersembunyi (`stty -echo`), tanpa nilai default.
- Skrip **menolak** dijalankan ulang bila sudah ada administrator aktif, kecuali
  ditambahkan `--force` secara sadar.
- Tidak dapat dijalankan lewat browser (akan menolak dengan HTTP 403 dan pesan
  "hanya dapat dijalankan dari command line").
- Aksi tercatat di `activity_events` dengan tipe `admin_bootstrapped`.

---

## 8. Membuktikan data benar-benar masuk MySQL

Setelah registrasi + satu challenge selesai, jalankan:

```bash
mysql -u cyberlab -p cyberlab_db -e "
  SELECT id, username, email, role, is_active, last_login_at FROM users;
  SELECT user_id, display_name, avatar FROM user_profiles;
  SELECT user_id, total_xp, total_points, current_level, challenges_solved FROM user_progress;
  SELECT user_id, challenge_id, status, attempt_count, hints_used, solved_at FROM challenge_submissions;
  SELECT user_id, achievement_code FROM user_achievements;
"
```

Contoh keluaran nyata dari pengujian di sandbox ini:

```
users:            id=1 username=nov4 email=nov4@contoh.id role=user is_active=1
password_hash:    $2y$10$...           (bcrypt, bukan plaintext)
user_profiles:    user_id=1 display_name=Nov4 avatar=neon
user_progress:    user_id=1 total_xp=120 total_points=100 current_level=2 challenges_solved=1
submissions:      crypto-rot13 status=solved solved_at=...
user_achievements: first_blood
```

Cek juga bahwa password **tidak** tersimpan plaintext:

```sql
SELECT username, password_hash FROM users;
-- password_hash selalu diawali $2y$ (bcrypt) atau algoritma PASSWORD_DEFAULT lain
```

---

## 9. Menjalankan test

Test suite tidak memakai framework (tidak perlu Composer) dan memakai database terpisah
(default: `cyberlab_test`) sehingga data aplikasi tidak tersentuh.

```bash
# siapkan kredensial test (opsional; default memakai DB_* + nama cyberlab_test)
export TEST_DB_HOST=127.0.0.1
export TEST_DB_PORT=3306
export TEST_DB_NAME=cyberlab_test
export TEST_DB_USER=cyberlab
export TEST_DB_PASSWORD=GANTI_PASSWORD_KUAT

php tests/run.php                 # jalankan semua test
php tests/run.php --filter=login  # filter berdasarkan nama grup/test
php tests/run.php --list          # daftar test tanpa menjalankan
```

User database butuh hak `CREATE` untuk membuat database test, mis.:

```sql
CREATE DATABASE IF NOT EXISTS cyberlab_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON cyberlab_test.* TO 'cyberlab'@'localhost';
```

Untuk menjalankan suite yang sama di PostgreSQL:

```bash
export TEST_DB_DRIVER=pgsql
export TEST_DB_HOST=127.0.0.1
export TEST_DB_PORT=5432
export TEST_DB_NAME=cyberlab_test
export TEST_DB_USER=postgres
export TEST_DB_PASSWORD=GANTI_PASSWORD_KUAT

php tests/run.php
```

User database butuh hak `CREATE DATABASE`; skema Postgres
(`database/schema.pgsql.sql`) diimpor otomatis ke database test, dan tiap test
mengosongkan tabel dengan `TRUNCATE ... RESTART IDENTITY CASCADE`.

Cakupan test (92 test, 744 assertion):

| Grup | Isi |
| --- | --- |
| `01_registration` | registrasi sukses (users + profil + progres + settings), duplikat username/email (termasuk beda kapitalisasi), email tidak valid, kebijakan username, password lemah, konfirmasi tidak cocok, syarat belum dicentang, hash bcrypt, tidak ada password pada pesan error |
| `02_login_session` | login via username & email, password salah (pesan generik), akun nonaktif, pesan sama untuk akun tak dikenal, regenerasi session id, throttling, SQL injection pada form login, logout, atribut cookie, idle timeout |
| `03_authorization_csrf` | redirect untuk anonim, 401 JSON untuk API, user login lolos guard, role admin dari database (naik/turun langsung berlaku), akun dinonaktifkan kehilangan akses, CSRF valid/kosong/salah/rotasi, metode selain POST ditolak |
| `04_challenges` | flag benar (submission + poin + XP + achievement), flag salah (attempt tanpa hadiah), hadiah tidak berlipat, challenge tak dikenal, hint & pengurangan hadiah, isolasi antar pengguna, rollback saat penyimpanan gagal, integritas dataset, solvability `crypto-rot13` & `crypto-base64` |
| `05_profile` | update profil & preferensi, validasi display name/avatar/tema, isolasi antar pengguna, ganti password (password lama salah, sukses + sesi berakhir, kebijakan password), tidak ada hash pada data dashboard |
| `06_admin_security` | admin menonaktifkan akun lain, tidak bisa menonaktifkan diri sendiri, admin aktif terakhir tidak dapat diturunkan, role tidak valid, pencarian admin aman SQLi, isolasi data dashboard, impor `localStorage` (validasi ID, anti klaim ganda, total klien diabaikan), pesan error koneksi database tanpa kredensial, rollback transaksi, escape HTML/JSON, `ON DELETE CASCADE` |
| `07_bootstrap_tools` | pembuatan admin (lengkap + audit log), penolakan inisialisasi ulang, kebijakan password pada `--force`, promote, penjagaan CLI, sinkronisasi migrasi dengan `schema.sql` |
| `08_hardening` | header keamanan (nosniff, frame options, CSP tanpa `unsafe-inline` untuk skrip), halaman error 403/404/500, aturan `.htaccess`, bootstrap JSON island (bukan skrip inline), `robots.txt`, aset tanpa sumber daya eksternal |
| `09_levels_achievements` | kurva level `100*(L-1)^2` + batas level 30, achievement bertingkat (triage, crypto_initiate, level_five) tanpa duplikasi, agregasi dashboard per kategori, penolakan data poin/XP/status dari klien |
| `10_postgres_sessions` | dialek upsert (`ON DUPLICATE KEY` vs `ON CONFLICT DO NOTHING`), fragmen jendela waktu & lockout, DSN Postgres + `sslmode`/`DB_SCHEMA`, pemecah skrip SQL (string/komentar/blok dolar), keutuhan & sinkronisasi skema Postgres, kesepadanan tabel dengan skema MySQL, sesi berbasis database (tulis/baca/hapus/kedaluwarsa/gc), pemilihan `SESSION_DRIVER`, struktur `vercel.json` |

---

## 10. Keamanan: keputusan desain

- **Password**: `password_hash()` dengan `PASSWORD_DEFAULT`, verifikasi `password_verify()`,
  rehash otomatis bila algoritma default berubah. Hash tidak pernah dikirim ke browser,
  tidak pernah masuk log, dan tidak pernah muncul pada pesan error.
- **Sesi**: cookie `cyberlab_session` dengan `HttpOnly`, `SameSite=Lax`, `Secure` saat HTTPS,
  `session.use_strict_mode=1`, regenerasi id saat login/logout, idle + absolute timeout.
  Data autentikasi tidak pernah disimpan di `localStorage`.
- **CSRF**: token 32 byte per sesi, dikirim sebagai field `_csrf` pada form dan header
  `X-CSRF-Token` pada API; token dirotasi setelah login/logout. Token salah → HTTP 419.
- **SQLi**: seluruh query memakai PDO prepared statement dengan
  `PDO::ATTR_EMULATE_PREPARES = false`; tidak ada string query yang disusun dari input.
- **Otorisasi**: setiap halaman/endpoint memanggil `Guard::requireAuth()` /
  `Guard::requireAdmin()`; role dibaca ulang dari database tiap request, sehingga
  penonaktifan akun atau penurunan role langsung berlaku.
- **Validasi**: semua aturan dijalankan di server (`Validator`, `PasswordPolicy`,
  `UsernamePolicy`), termasuk validasi tipe/panjang pada API.
- **Integritas hadiah**: poin/XP/status/user id dari klien diabaikan. Server memverifikasi
  flag terhadap hash dataset, mengunci baris progres (`SELECT ... FOR UPDATE`), mencatat
  submission secara idempoten, dan menulis semua perubahan dalam satu transaksi.
- **Throttling**: tabel `login_attempts` (bukan cookie) membatasi percobaan login dengan
  dua penghitung terpisah — per akun (5 gagal / 15 menit) dan per alamat IP (20 gagal /
  15 menit) — sehingga penyerang tidak bisa menghindar hanya dengan berganti IP, tanpa
  memblokir pengguna sah yang berbagi NAT. Sisa waktu dihitung di sisi database agar
  tidak terpengaruh perbedaan zona waktu PHP vs MySQL.
- **Header keamanan**: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
  `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, dan CSP ketat
  (`default-src 'self'`, `object-src 'none'`, `base-uri 'none'`, `frame-ancestors 'self'`).
  Karena CSP melarang skrip inline, data sesi untuk UI dikirim sebagai
  `<script type="application/json" id="cyberlab-data">` dan dibaca oleh `app.js`.
- **Halaman error**: 403 (bukan redirect) untuk pengguna terautentikasi tanpa izin,
  404 untuk alamat tidak dikenal (`public/404.php` + `ErrorDocument`), dan 500 yang
  menyembunyikan detail teknis.
- **Berkas publik**: `public/.htaccess` mematikan directory listing, memblokir berkas
  tersembunyi (`.env`, `.git`) serta berkas `.sql/.log/.md`, dan hanya mengizinkan
  metode GET/POST/HEAD.
- **Tidak ada backdoor**: tidak ada master password, tidak ada akun admin default, tidak ada
  route tersembunyi. Administrator dibuat hanya lewat `bin/create-admin.php` (khusus CLI).

---

## 11. Troubleshooting

| Gejala | Penyebab umum | Solusi |
| --- | --- | --- |
| "Tidak dapat terhubung ke database. Periksa konfigurasi server." | kredensial/host/port salah, MySQL mati, ekstensi `pdo_mysql` tidak aktif | cek `php -m \| grep pdo_mysql`; uji `mysql -u cyberlab -p -h 127.0.0.1 cyberlab_db`; lihat `storage/logs/app.log` |
| `SQLSTATE[HY000] [1045] Access denied` | user/password salah atau host user tidak cocok | buat user dengan host yang benar (`'cyberlab'@'127.0.0.1'`) dan `FLUSH PRIVILEGES` |
| `SQLSTATE[HY000] [2002] Connection refused` | MySQL tidak berjalan / port beda | `sudo systemctl status mysql`; set `DB_PORT` sesuai (`3306`, `3307`, socket) |
| Halaman putih / 500 | error PHP, folder `storage` tidak writable | `sudo chown -R www-data storage`; lihat `storage/logs/app.log`; sementara `APP_DEBUG=true` untuk detail |
| Login selalu "Username/email atau password salah" | password salah, akun nonaktif, atau tabel `users` kosong | cek `SELECT username, is_active FROM users;` |
| "Terlalu banyak percobaan login" | throttling aktif (5 gagal / 15 menit) | tunggu 15 menit atau hapus baris terkait: `DELETE FROM login_attempts WHERE identifier = '...'` |
| Form ditolak "Sesi kedaluwarsa" (419) | cookie sesi hilang / token CSRF kedaluwarsa | pastikan cookie aktif, refresh halaman, cek `SESSION_SECURE_COOKIE` (harus `false` saat HTTP) |
| Redirect loop ke `/login.php` | cookie `Secure` dipaksa tanpa HTTPS | set `SESSION_SECURE_COOKIE=false` pada lingkungan HTTP lokal |
| Aset CSS/JS 404 | document root salah (menunjuk akar repo) | arahkan document root ke `public/` |
| Impor `localStorage` menolak semua | ID challenge lama tidak ada di dataset baru | normal; hanya ID pada `app/Data/challenges.php` yang diterima |

Melihat log:

```bash
tail -n 50 storage/logs/app.log
```

---

## 12. HTTPS untuk deployment

1. Pasang sertifikat (Let's Encrypt):

   ```bash
   sudo apt install certbot python3-certbot-nginx
   sudo certbot --nginx -d lab.contoh.id
   ```

2. Set `SESSION_SECURE_COOKIE=true` di `.env` dan `APP_ENV=production`, `APP_DEBUG=false`.
3. Aktifkan redirect HTTP → HTTPS pada web server.
4. Tambahkan header keamanan (`X-Content-Type-Options`, `X-Frame-Options`,
   `Referrer-Policy`, dan HSTS setelah yakin HTTPS stabil).
5. Pastikan `.env`, `storage/`, dan folder aplikasi **tidak** dapat diakses langsung
   dari web (document root hanya `public/`).

---

## 13. Migrasi progres lama (opt-in)

Versi sebelumnya menyimpan progres di `localStorage` (`cyberlab_progress_v3`, `v2`,
`cyberlab_progress`). Setelah login, aplikasi menawarkan dialog impor:

1. Kunci lama dibaca, lalu disalin ke `cyberlab_progress_backup_v1` sebagai cadangan.
2. Hanya ID challenge yang benar-benar ada di dataset yang dikirim ke server.
3. Server menghitung ulang hadiah (poin/XP), menolak klaim ganda
   (`local_progress_imports` unik per `user_id + payload_hash`), dan mengabaikan total
   dari klien.
4. Setelah server mengonfirmasi, aplikasi baru menghapus kunci lama.

---

## 14. Status verifikasi

Diverifikasi langsung pada sandbox pengembangan (MariaDB 10.11.21 di-build dari sumber,
PHP 8.3 via runtime WebAssembly, koneksi PDO TCP nyata ke server database):

| Yang diverifikasi | Hasil |
| --- | --- |
| `database/schema.sql` diimpor ke database kosong | ✅ 11 tabel dibuat |
| `database/migrations/001_initial_schema.sql` diimpor ke database lain | ✅ 11 tabel, tanpa `CREATE DATABASE`/`USE` |
| `database/schema.pgsql.sql` diimpor ke **PostgreSQL 16 sungguhan** (pgserver), schema `cyberlab` | ✅ 11 tabel, 5 trigger `updated_at`, 29 index |
| Seluruh SQL hasil porting dijalankan ulang di PostgreSQL 16 | ✅ **19/19 pemeriksaan**: upsert idempoten (`rowCount` 1 → 0), `serial` + `LASTVAL()`, trigger `updated_at`, CHECK `role`/`status`, jendela waktu + sisa lockout, pembersihan riwayat 2 hari, sesi + `gc`, agregasi `COALESCE` |
| `php tests/run.php` (terhadap MariaDB nyata) | ✅ **92 test lulus, 0 gagal, 744 assertion** |
| Registrasi lewat HTTP | ✅ 302 → `/login.php`, baris `users`/`user_profiles`/`user_progress`/`user_settings` terisi |
| Registrasi tidak valid lewat HTTP | ✅ pesan error tampil, username/email dipertahankan, password tidak pernah dipantulkan |
| Login salah lewat HTTP | ✅ pesan generik + username dipertahankan, tanpa bocoran akun |
| Login lewat HTTP | ✅ 302 → `/`, `last_login_at` terisi, cookie sesi baru (session id berubah) |
| Atribut cookie sesi (header nyata) | ✅ `cyberlab_session=...; path=/; HttpOnly; SameSite=Lax` |
| Header keamanan (header nyata) | ✅ `content-security-policy` (script-src 'self'), `x-content-type-options: nosniff`, `x-frame-options`, `referrer-policy`, `permissions-policy` |
| Submit flag benar / duplikat / salah / hint | ✅ `solved` (+100 poin, +120 XP, level 2, `first_blood`), `already_solved`, `incorrect`, hint tercatat |
| Impor `localStorage` / klaim ulang / total klien | ✅ `imported` (+90 poin, +100 XP), ID palsu dilewati, klaim kedua `already_imported`, total 999999 diabaikan |
| CSRF token salah / tanpa login pada API | ✅ HTTP 419 / HTTP 401 |
| Akses `/admin/index.php` sebagai user biasa | ✅ HTTP 403 + halaman "Akses ditolak" |
| Panel admin: daftar pengguna, pencarian, aktif/nonaktif | ✅ HTTP 200; `is_active` berubah di database; user nonaktif tidak bisa login |
| Logout | ✅ GET tidak mengakhiri sesi; POST menghapus sesi; cookie lama → API 401 |
| Ganti password | ✅ password lama salah ditolak; sukses → sesi berakhir; password baru berlaku, password lama gagal |
| Update profil (nama, bio, avatar, tema, bahasa, reduced motion) | ✅ tersimpan di `user_profiles` + `user_settings` |
| Halaman 404 / `robots.txt` | ✅ HTTP 404 + halaman aplikasi; `Disallow: /` |
| Skema yang sama dipasang di **Supabase** (proyek `nexora-portfolio`, schema `cyberlab`) | ✅ 11 tabel, 5 trigger, 29 index, migrasi `001_initial_schema`; `ON CONFLICT ... DO NOTHING` (menyisipkan 1 → 0 baris) dan trigger `updated_at` dibuktikan dengan query sungguhan |
| Akun admin awal di Supabase (password acak, bukan default) | ✅ baris `users` (role admin) + `user_profiles` + `user_progress` + `user_settings` |
| Lint sintaks seluruh berkas PHP (85 berkas) | ✅ 0 error |
| Sintaks JavaScript (`node --check`) | ✅ `app.js` dan `terminal.js` valid |

**Yang tidak dapat dijalankan di sandbox ini** (dan karena itu tidak diklaim):

- `bin/create-admin.php` dan `bin/build-migration.php` **sebagai proses CLI PHP nyata** —
  sandbox tidak menyediakan binary PHP CLI (PHP hanya tersedia sebagai runtime
  WebAssembly tanpa SAPI CLI). Yang diverifikasi: (a) kedua skrip menolak eksekusi dari
  SAPI web dengan HTTP 403, (b) seluruh logika `bin/create-admin.php` dipindah ke
  `app/Services/AdminBootstrapService.php` dan dieksekusi nyata (membuat admin,
  menolak inisialisasi ulang, menolak password lemah, promote), (c) logika
  `bin/build-migration.php` dipindah ke `app/Support/SchemaTool.php`, dan berkas migrasi
  hasilnya diimpor nyata ke database.
- Uji browser visual (tangkapan layar) tidak dijalankan; verifikasi UI dilakukan lewat
  HTML yang dihasilkan server pada setiap halaman.
- Pengujian pada MySQL 8.0 Oracle: lingkungan sandbox memakai MariaDB 10.11. Skema hanya
  memakai fitur yang kompatibel dengan MySQL 8 (`InnoDB`, `utf8mb4_unicode_ci`,
  `DATETIME`, `ENUM`, FK `CASCADE`).
- **PHP ↔ PostgreSQL belum dijalankan end-to-end.** Runtime PHP di sandbox (WebAssembly)
  hanya punya `pdo_mysql` dan `pdo_sqlite`, tanpa `pdo_pgsql`, dan tidak ada binary PHP CLI
  berkas `pdo_pgsql`. Yang diverifikasi: (a) kontrak dialek/DSN/atribut lewat test PHP,
  (b) eksekusi SQL hasil porting di PostgreSQL 16 lokal **dan** di Supabase. Query yang
  memakai PDO khusus Postgres (mis. `lastInsertId()`/`LASTVAL()`) terbukti pada level
  database, bukan lewat driver PHP.
- **Deployment Vercel belum dijalankan.** `vercel.json` disediakan (runtime PHP komunitas)
  dan strukturnya diuji, tetapi belum di-deploy/di-smoke-test, karena Vercel tidak
  menyediakan runtime PHP resmi dan kredensial database produksi tidak tersedia di sandbox.

---

## 15. Deploy ke Supabase & Vercel

Panduan lengkap: **[docs/DEPLOY.md](docs/DEPLOY.md)**. Ringkasnya:

1. **Database (Supabase)** — impor `database/schema.pgsql.sql` ke schema tujuan
   (`psql "$DATABASE_URL" -f database/schema.pgsql.sql`, atau buat schema `cyberlab`
   lebih dulu).
2. **Environment** — isi variabel berikut di Vercel (Settings → Environment Variables):

   | Variabel | Nilai |
   | --- | --- |
   | `APP_ENV` | `production` |
   | `APP_DEBUG` | `false` |
   | `APP_URL` | `https://<nama-proyek>.vercel.app` |
   | `DB_DRIVER` | `pgsql` |
   | `DB_HOST` | `db.<project-ref>.supabase.co` (atau host pooler `aws-0-<region>.pooler.supabase.com`) |
   | `DB_PORT` | `5432` (langsung) atau `6543` (pooler) |
   | `DB_NAME` | `postgres` |
   | `DB_USER` | `postgres` (langsung) atau `postgres.<project-ref>` (pooler) |
   | `DB_PASSWORD` | password database proyek Supabase |
   | `DB_SSLMODE` | `require` |
   | `DB_SCHEMA` | `cyberlab` (kosongkan bila memakai `public`) |
   | `SESSION_DRIVER` | `database` — **wajib** di Vercel, filesystem tidak persisten |
   | `SESSION_SECURE_COOKIE` | `true` |
   | `LOG_PATH` | `/tmp/cyberlab.log` (satu-satunya direktori writable) |

3. **Vercel** — import repositori, framework *Other*, lalu deploy.
   `vercel.json` sudah memetakan `public/*.php` (termasuk `admin/` dan `api/`) ke
   runtime PHP komunitas `vercel-php` dan menyalin `app/`, `config/`, `database/`
   ke dalam function.

> ⚠️ **Batas kejujuran.** Vercel **tidak** menyediakan runtime PHP resmi; konfigurasi ini
> memakai runtime komunitas (`vercel-php@0.7.2`). Repositori ini sudah menyiapkan
> konfigurasinya dan menguji strukturnya lewat test suite, tetapi **belum pernah
> di-deploy atau di-smoke-test** dari lingkungan ini. Untuk produksi yang serius,
> hosting PHP-FPM + PostgreSQL (Railway, Render, Fly.io, atau VPS) lebih dapat diprediksi —
> aplikasi ini tidak bergantung pada Vercel sama sekali.

---

## 16. Lisensi

Lihat berkas [LICENSE](LICENSE).
