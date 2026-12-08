# Deploy CyberLab ke Supabase (+ Vercel)

Dokumen ini menjelaskan cara menjalankan CyberLab V4 dengan **PostgreSQL di Supabase**
sebagai database dan, bila diinginkan, **Vercel** sebagai host.

> Sebelum mulai, baca bagian **Batas dan risiko** di bawah. Vercel bukan platform PHP
> resmi; bagian Vercel pada dokumen ini adalah jalur *eksperimental*.

---

## 0. Ringkasan arsitektur

```
Browser ──HTTPS──> PHP (Vercel function / VPS / shared hosting)
                        │  pdo_pgsql
                        ▼
              PostgreSQL (Supabase)
                 schema: cyberlab
```

Yang membuat kombinasi ini bekerja:

| Prasyarat | Alasan |
| --- | --- |
| `DB_DRIVER=pgsql` | Aplikasi otomatis memakai dialek Postgres (`ON CONFLICT`, `EXTRACT(EPOCH ...)`, `UTF8`). |
| `DB_SSLMODE=require` | Supabase menolak koneksi tanpa TLS. |
| `DB_SCHEMA=cyberlab` | Bila tabel tidak diletakkan di schema `public`. Aplikasi menjalankan `SET search_path` setelah connect. |
| `SESSION_DRIVER=database` | Filesystem Vercel **read-only** dan tidak dibagi antar instance; sesi disimpan di tabel `sessions`. |
| `LOG_PATH=/tmp/cyberlab.log` | Satu-satunya direktori writable di Vercel. |

---

## 1. Menyiapkan database Supabase

### 1.1 Buat proyek

1. Buka <https://supabase.com/dashboard> → **New project**.
2. Pilih region terdekat (mis. `ap-southeast-1` untuk Indonesia).
3. Simpan **database password** — nilainya dipakai sebagai `DB_PASSWORD`.
4. Tunggu sampai status proyek `ACTIVE_HEALTHY`.

### 1.2 Impor skema

Ambil connection string di **Project Settings → Database** lalu jalankan:

```bash
psql "$DATABASE_URL" -f database/schema.pgsql.sql
```

Verifikasi (harus 11 baris):

```sql
SELECT table_name FROM information_schema.tables
WHERE table_schema = 'public' ORDER BY 1;
```

### 1.3 Opsi: schema khusus (berbagi satu proyek)

Bila proyek Supabase sudah dipakai aplikasi lain, taruh tabel CyberLab di schema
sendiri agar tidak tercampur:

```sql
CREATE SCHEMA IF NOT EXISTS cyberlab;
SET search_path TO cyberlab, public;
-- lalu jalankan isi database/schema.pgsql.sql
```

Lalu set `DB_SCHEMA=cyberlab` pada aplikasi. Schema ini **tidak** diekspos oleh
PostgREST/REST API Supabase (yang hanya melayani `public` dan `graphql_public`),
sehingga tabel CyberLab tidak bisa diakses lewat anon key.

### 1.4 Membuat administrator pertama

Jalur web sengaja tidak punya pembuatan admin. Pilih salah satu:

**A. Dari mesin Anda (disarankan)** — butuh PHP CLI dengan `pdo_pgsql`:

```bash
export DB_DRIVER=pgsql
export DB_HOST=db.<project-ref>.supabase.co
export DB_PORT=5432
export DB_NAME=postgres
export DB_USER=postgres
export DB_PASSWORD=...
export DB_SSLMODE=require
export DB_SCHEMA=cyberlab

php bin/create-admin.php --create --username=rootsec --email=rootsec@contoh.id
```

**B. Daftar lewat web lalu naikkan role** (tidak butuh CLI):

```sql
-- setelah mendaftar akun biasa di aplikasi
UPDATE cyberlab.users SET role = 'admin' WHERE username = 'rootsec';
```

---

## 2. Deploy ke Vercel (eksperimental)

### 2.1 Import repositori

1. <https://vercel.com/new> → import `FJProgrammer180/CTF-LAB-`.
2. Framework preset: **Other**. Build command & output directory: **kosongkan**.
3. Root directory: repositori (root).

`vercel.json` sudah berisi:

- `builds` → setiap `public/**/*.php` memakai runtime `vercel-php@0.7.2`,
  dengan `includeFiles` untuk `app/`, `config/`, dan `database/`.
  Aset statis `public/assets/**` memakai `@vercel/static`.
- `routes` → `/` ke `public/index.php`, `/assets/*` ke `public/assets/*`,
  sisanya ke `public/$1`.

### 2.2 Environment variables

Set di **Settings → Environment Variables** (Production + Preview):

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<nama-proyek>.vercel.app
APP_TIMEZONE=Asia/Jakarta

DB_DRIVER=pgsql
DB_HOST=db.<project-ref>.supabase.co
DB_PORT=5432
DB_NAME=postgres
DB_USER=postgres
DB_PASSWORD=<password database Supabase>
DB_SSLMODE=require
DB_SCHEMA=cyberlab

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_ABSOLUTE_TIMEOUT=43200

LOG_PATH=/tmp/cyberlab.log
LOG_LEVEL=warning
```

> **Pooler.** Bila memakai connection pooler Supabase (port `6543`), nilai yang berubah:
> `DB_PORT=6543` dan `DB_USER=postgres.<project-ref>`; host menjadi
> `aws-0-<region>.pooler.supabase.com`. Pooler berjalan pada mode *transaction*,
> sehingga `SET search_path` bisa hilang antar transaksi — untuk mode ini, taruh tabel
> di schema `public` (yaitu `DB_SCHEMA` kosong) atau gunakan koneksi langsung port `5432`.

### 2.3 Deploy

```bash
# dengan Vercel CLI
npm i -g vercel
vercel link --yes --project cyberlab
vercel env pull .env.vercel    # opsional: sinkronkan variabel ke lokal
vercel --prod
```

Atau cukup lewat dashboard (Import → Deploy). Setiap push ke branch produksi
akan memicu deploy baru.

---

## 3. Alternatif hosting PHP (lebih stabil)

Kalau Vercel terasa terlalu eksperimental, aplikasi ini jalan tanpa perubahan pada:

| Platform | Cara |
| --- | --- |
| **VPS** (Ubuntu) | nginx + PHP-FPM + `pdo_pgsql`, lihat README bagian 6.3 |
| **Shared hosting** | unggah seluruh isi repo, document root → `public/`, isi `.env` dengan `DB_DRIVER=pgsql` |
| **Railway / Render / Fly.io** | PHP-FPM + Postgres; set env var yang sama seperti tabel di atas |
| **Docker** | image `php:8.3-fpm` + `docker-php-ext-install pdo_pgsql` |

Pada hosting dengan filesystem persisten, `SESSION_DRIVER=file` (default) tetap
aman; `database` hanya wajib untuk platform serverless.

---

## 4. Verifikasi setelah deploy

```bash
BASE=https://<domain>

curl -s -o /dev/null -w '%{http_code}\n' $BASE/login.php          # 200
curl -s -o /dev/null -w '%{http_code}\n' $BASE/robots.txt         # 200
curl -s -o /dev/null -w '%{http_code}\n' $BASE/404.php            # 404
curl -sI $BASE/login.php | grep -i 'content-security-policy'      # ada
```

Lalu di browser: login, buka dashboard, submit satu flag, dan pastikan angka
berubah — itu membuktikan tulis-baca ke PostgreSQL berhasil.

Cek tabel sesi ikut terpakai:

```sql
SELECT count(*) FROM cyberlab.sessions;
```

---

## 5. Batas dan risiko

- **Vercel tidak mendukung PHP secara resmi.** `vercel.json` memakai runtime komunitas
  `vercel-php@0.7.2`. Versi runtime bisa berubah/dipensiunkan; bila build gagal, ganti
  nomor versinya atau gunakan host PHP biasa.
- **Konfigurasi ini belum di-deploy dari repositori ini.** Strukturnya diuji oleh test
  suite (`tests/cases/10_postgres_sessions.php`), tetapi belum ada smoke test pada URL
  Vercel sungguhan.
- **`.htaccess` diabaikan** di Vercel (bukan Apache). Header keamanan tetap dikirim
  aplikasi; aturan `.htaccess` hanya relevan untuk Apache.
- **Rate limiting & sesi** memakai database — pastikan `login_attempts` dan `sessions`
  ikut terimpor, jika tidak login akan gagal dengan error 500.
- **Cold start** function PHP menambah latensi ~1–3 detik pada request pertama.
- **Backup**: aktifkan Point-in-Time Recovery / backup harian di Supabase sebelum dipakai
  serius.
