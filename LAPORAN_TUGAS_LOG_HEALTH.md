# LAPORAN TUGAS
# LOG TERSTRUKTUR DAN ENDPOINT KESEHATAN

## Identitas

| Keterangan | Isi |
|---|---|
| Nama | **Muhammad Arief** |
| NIM | **24/SV** |
| Kelas | **AA** |
| Mata Kuliah | Pemrograman Lanjut |
| Repository | https://github.com/muhammadariefand/uts-pl-24-545740-sv-25748-v2 |
| Branch tugas | `feature/dockerfiles` |

> Laporan ini dilengkapi dengan hasil pengujian Docker aktual pada 7 November
> 2026. Cookie, token, password, dan data pribadi tidak disertakan.

---

## 1. Deskripsi Proyek

KasMuda Desa adalah aplikasi pencatatan kas keuangan muda-mudi desa. Sistem
terdiri atas:

- Backend Laravel sebagai REST API.
- Laravel Sanctum untuk autentikasi token.
- Frontend Vue.js untuk antarmuka pengguna.
- MySQL sebagai database.
- FrankenPHP sebagai server aplikasi Laravel.
- Nginx sebagai web server frontend.
- Docker Compose untuk menjalankan seluruh service.

Tugas ini menambahkan kemampuan observability, yaitu log terstruktur,
endpoint kesehatan, healthcheck Docker, dan pembatasan ukuran log.

## 2. Repository dan Arsitektur

Repository proyek:

<https://github.com/muhammadariefand/uts-pl-24-545740-sv-25748-v2>

Arsitektur aplikasi:

```text
Browser / Postman
        |
        v
Frontend Vue.js + Nginx :80
        |
        | /api/
        v
Laravel API + FrankenPHP :8000
        |
        v
MySQL :3306
        |
        v
Named volume mysql_data
```

Komunikasi antarkontainer menggunakan nama service Docker Compose:

- Backend terhubung ke database menggunakan host `db`.
- Nginx frontend meneruskan request API ke `backend:8000`.
- Data MySQL disimpan pada named volume `mysql_data`.

## 3. Struktur Perubahan

File utama yang berkaitan dengan tugas:

| File | Perubahan |
|---|---|
| `backend/app/Http/Controllers/HealthController.php` | Endpoint `/health` |
| `backend/app/Http/Controllers/Api/AuthController.php` | Log login/logout |
| `backend/app/Http/Controllers/Api/TransactionController.php` | Log CRUD dan validasi |
| `backend/config/logging.php` | Channel log stdout JSON |
| `backend/config/database.php` | Timeout koneksi database |
| `backend/routes/web.php` | Route `/health` |
| `backend/tests/Feature/HealthTest.php` | Test health sehat dan sakit |
| `docker-compose.yml` | Healthcheck dan rotasi log |
| `README.md` | Dokumentasi penggunaan dan observability |

## 4. Konfigurasi Log ke stdout

Laravel dikonfigurasi untuk menggunakan channel `stdout` dengan formatter
JSON.

Konfigurasi pada `backend/.env.example`:

```env
LOG_CHANNEL=stdout
LOG_LEVEL=info
LOG_STDOUT_FORMATTER=Monolog\Formatter\JsonFormatter
```

Channel `stdout` pada `backend/config/logging.php` menggunakan:

```php
'stream' => 'php://stdout',
'formatter' => env(
    'LOG_STDOUT_FORMATTER',
    Monolog\Formatter\JsonFormatter::class
),
```

Dengan konfigurasi ini, log Laravel tidak hanya tersimpan di dalam filesystem
container, tetapi dapat dibaca menggunakan:

```powershell
docker compose logs backend
```

atau secara realtime:

```powershell
docker compose logs -f backend
```

### Bukti log ke Docker

[Bukti aktual tercantum pada PDF: docker compose logs backend]

Contoh log:

```json
{
  "message": "transaction.created",
  "context": {
    "actor": "user",
    "user_id": 1,
    "transaction_id": 3,
    "type": "income",
    "amount": 12345,
    "transaction_date": "2026-11-01T00:00:00+00:00"
  },
  "level_name": "INFO",
  "channel": "production"
}
```

## 5. Log Terstruktur dan Konteksnya

Log menggunakan nama event yang konsisten dan field konteks yang menjelaskan
siapa melakukan apa serta alasan atau detail kejadiannya.

### 5.1 Login berhasil

Event:

```text
auth.login.success
```

Konteks:

```json
{
  "actor": "user",
  "user_id": 1,
  "identity": "not logged"
}
```

Penjelasan:

- `actor` menjelaskan pelaku.
- `user_id` mengidentifikasi pengguna.
- Identitas akun tidak dicatat karena tidak diperlukan untuk observabilitas.
- Password, token, email, dan data pribadi tidak pernah dicatat.

### 5.2 Transaksi berhasil dibuat

Event:

```text
transaction.created
```

Konteks:

```json
{
  "actor": "user",
  "user_id": 1,
  "transaction_id": 3,
  "type": "income",
  "amount": 12345,
  "transaction_date": "2026-11-01T00:00:00+00:00"
}
```

Penjelasan:

- Siapa: `user_id`.
- Apa: transaksi berhasil dibuat.
- Detail: ID, jenis, jumlah, dan tanggal transaksi.

### 5.3 Validasi transaksi gagal

Event:

```text
transaction.validation_failed
```

Konteks:

```json
{
  "actor": "user",
  "user_id": 1,
  "action": "create",
  "reason": "request validation failed",
  "errors": {
    "type": ["The selected type is invalid."],
    "title": ["The title field is required."],
    "amount": ["The amount field must be at least 1."]
  }
}
```

Penjelasan:

- Siapa: `user_id`.
- Apa: request transaksi ditolak.
- Penyebab: field request tidak memenuhi aturan validasi.
- Respons API tetap menggunakan HTTP `422`.

### 5.4 Database atau cache gagal

Event database:

```text
health.database_failed
```

Contoh konteks:

```json
{
  "actor": "healthcheck",
  "component": "database",
  "reason": "Database TCP check failed",
  "exception": "RuntimeException"
}
```

Event cache:

```text
health.cache_failed
```

Contoh konteks:

```json
{
  "actor": "healthcheck",
  "component": "cache",
  "reason": "database dependency is unavailable"
}
```

### Ringkasan log

| Event | Siapa | Apa | Penyebab/detail |
|---|---|---|---|
| `auth.login.success` | `user_id` | Login berhasil | Email pengguna |
| `transaction.created` | `user_id` | Transaksi dibuat | ID, tipe, jumlah, tanggal |
| `transaction.validation_failed` | `user_id` | Validasi gagal | Field yang salah |
| `health.database_failed` | Healthcheck | Database gagal | Error koneksi |
| `health.cache_failed` | Healthcheck | Cache gagal | Dependency database gagal |

### Bukti log terstruktur

[Bukti aktual event login tercantum pada PDF]

[Bukti aktual event transaction.created tercantum pada PDF]

[Bukti aktual event transaction.validation_failed tercantum pada PDF]

[Bukti aktual event dependency failure tercantum pada PDF]

## 6. Endpoint `/health`

Endpoint kesehatan tersedia pada:

```text
GET http://localhost:8000/health
```

Endpoint tidak hanya memeriksa apakah port backend terbuka. Endpoint melakukan:

1. Pemeriksaan koneksi database.
2. Query `SELECT 1`.
3. Penulisan data sementara ke cache.
4. Pembacaan kembali data cache.
5. Penghapusan data sementara dari cache.

### Respons ketika sehat

Jika database dan cache aktif, endpoint membalas HTTP `200`:

```json
{
  "status": "healthy",
  "checks": {
    "database": {
      "status": "up"
    },
    "cache": {
      "status": "up"
    }
  }
}
```

Perintah pengujian:

```powershell
curl.exe -i http://localhost:8000/health
```

[Bukti aktual HTTP 200 tercantum pada PDF]

### Respons ketika database gagal

Database dihentikan dengan sengaja:

```powershell
docker compose stop db
```

Setelah itu endpoint membalas HTTP `503`:

```json
{
  "status": "unhealthy",
  "checks": {
    "database": {
      "status": "down"
    },
    "cache": {
      "status": "down"
    }
  }
}
```

Perintah pengujian:

```powershell
curl.exe -i http://localhost:8000/health
```

[Bukti aktual HTTP 503 tercantum pada PDF]

Status `503` menunjukkan endpoint jujur terhadap dependency. Endpoint tidak
memberikan status sehat palsu ketika database mati.

## 7. Healthcheck Docker Compose

Healthcheck backend di `docker-compose.yml` memanggil:

```text
http://127.0.0.1:8000/health
```

Container backend dianggap sehat hanya jika endpoint mengembalikan HTTP `200`.
Jika endpoint mengembalikan `503`, healthcheck gagal.

Konfigurasi inti:

```yaml
healthcheck:
  test:
    - CMD-SHELL
    - >-
      php -r '$$context = stream_context_create(["http" => ["ignore_errors" =>
      true]]);
      @file_get_contents("http://127.0.0.1:8000/health");
      $$status = $$http_response_header[0] ?? "";
      exit(str_contains($$status, " 200 ") ? 0 : 1);'
  interval: 10s
  timeout: 5s
  retries: 3
  start_period: 30s
```

### Kondisi sehat

Perintah:

```powershell
docker compose up -d --build
docker compose ps
```

Output yang diharapkan:

```text
NAME                  SERVICE    STATUS
kepl-uts-backend-1    backend    Up (healthy)
kepl-uts-db-1         db         Up (healthy)
kepl-uts-frontend-1   frontend   Up
```

[Bukti aktual `docker compose ps` sehat tercantum pada PDF]

### Kondisi sakit

Perintah:

```powershell
docker compose stop db
Start-Sleep -Seconds 40
docker compose ps
```

Output yang diharapkan:

```text
NAME                  SERVICE    STATUS
kepl-uts-backend-1    backend    Up (unhealthy)
kepl-uts-frontend-1   frontend   Up
```

Database yang sengaja dihentikan akan berstatus `Exited`, sedangkan backend
berstatus `Up (unhealthy)` karena proses backend masih hidup tetapi dependency
database tidak tersedia.

[Bukti aktual `docker compose ps` unhealthy tercantum pada PDF]

### Pemulihan

Database dihidupkan kembali:

```powershell
docker compose start db
Start-Sleep -Seconds 40
docker compose ps
```

Backend kembali menjadi:

```text
Up (healthy)
```

[Bukti aktual status recovery tercantum pada PDF]

## 8. Pembatasan Ukuran Log

Semua service Compose menggunakan driver `json-file` dengan konfigurasi:

```yaml
logging:
  driver: json-file
  options:
    max-size: "10m"
    max-file: "3"
```

Artinya:

- Satu file log berukuran maksimal 10 MB.
- Docker menyimpan maksimal 3 file log.
- Rotasi mencegah log memenuhi seluruh ruang disk.

Konfigurasi dapat diverifikasi dengan:

```powershell
docker inspect --format '{{json .HostConfig.LogConfig}}' kepl-uts-backend-1
```

Output:

```json
{
  "Type": "json-file",
  "Config": {
    "max-file": "3",
    "max-size": "10m"
  }
}
```

[Bukti aktual `docker inspect` tercantum pada PDF]

## 9. Pengujian Otomatis

Feature test ditambahkan pada:

```text
backend/tests/Feature/HealthTest.php
```

Test yang dibuat:

1. Health endpoint membalas `200` ketika dependency tersedia.
2. Health endpoint membalas `503` ketika database tidak tersedia.

Perintah:

```powershell
cd backend
php artisan test
```

Hasil validasi:

```text
8 tests passed
19 assertions
```

[Bukti aktual output test tercantum pada PDF]

Frontend juga telah diuji dengan:

```powershell
cd frontend
npm run build
```

Hasil:

```text
vite build berhasil
```

## 10. Alur Data dan Healthcheck

### Alur request aplikasi

1. Pengguna mengakses frontend melalui browser.
2. Vue.js mengirim request menggunakan Axios.
3. Nginx meneruskan request `/api/` ke backend.
4. Laravel memvalidasi token Sanctum.
5. Controller memproses request.
6. Laravel membaca atau menyimpan data ke MySQL.
7. Laravel mengembalikan response JSON.
8. Vue.js menampilkan hasilnya kepada pengguna.

### Alur healthcheck

1. Docker menjalankan healthcheck backend secara berkala.
2. Healthcheck memanggil `/health`.
3. Laravel memeriksa database dan cache.
4. Laravel membalas `200` jika semua dependency aktif.
5. Laravel membalas `503` jika salah satu dependency gagal.
6. Docker menampilkan status `healthy` atau `unhealthy`.
7. Kegagalan dicatat sebagai log JSON melalui `docker compose logs`.

## 11. Langkah Menjalankan Proyek

### Menyiapkan environment

Buat file `.env` root dari `.env.example`:

```powershell
Copy-Item .env.example .env
```

Isi nilai rahasia seperti:

```env
APP_KEY=base64:...
MYSQL_PASSWORD=password-lokal
MYSQL_ROOT_PASSWORD=password-root-lokal
```

File `.env` tidak boleh di-commit.

### Menjalankan container

```powershell
docker compose up -d --build
```

### Memeriksa service

```powershell
docker compose ps
```

### Membaca log

```powershell
docker compose logs --tail=100 backend
```

### Menghentikan service tanpa menghapus data

```powershell
docker compose down
```

Jangan gunakan `docker compose down -v` jika data MySQL ingin dipertahankan.

## 12. Kendala dan Solusi

### 12.1 Tag image FrankenPHP tidak ditemukan

Tag awal `dunglas/frankenphp:1.8-php8.5-bookworm` tidak tersedia. Solusinya
menggunakan tag versi yang tersedia:

```text
dunglas/frankenphp:1.9-php8.5-bookworm
```

### 12.2 Database tidak sehat

Image `mysql:8.4` mengalami masalah pada lingkungan Docker yang digunakan.
Image diganti menjadi:

```text
mysql:8.0.36
```

Selain itu, service backend menunggu database melalui `depends_on` dan retry
migration sampai MySQL siap.

### 12.3 Healthcheck hanya memeriksa port

Pemeriksaan port tidak cukup karena port dapat terbuka walaupun database mati.
Solusinya adalah healthcheck memanggil endpoint `/health` yang melakukan
pemeriksaan database dan cache secara nyata.

### 12.4 Health endpoint lambat ketika database mati

Solusinya:

- Menambahkan `DB_TIMEOUT=2`.
- Menambahkan pemeriksaan TCP dengan timeout pendek.
- Tidak mencoba cache database lagi ketika dependency database sudah diketahui
  gagal.

## 13. Kesimpulan

Tugas log terstruktur dan endpoint kesehatan telah diterapkan pada KasMuda
Desa. Laravel sekarang mengirim log JSON ke output container, sehingga dapat
diamati menggunakan `docker compose logs`. Log memiliki konteks pelaku,
aktivitas, penyebab, dan detail operasi.

Endpoint `/health` melakukan pemeriksaan database dan cache secara nyata.
Endpoint mengembalikan `200` ketika sistem sehat dan `503` ketika dependency
gagal. Healthcheck Docker Compose menggunakan endpoint tersebut sehingga status
container berubah dua arah antara `healthy` dan `unhealthy`.

Ukuran log juga dibatasi dengan `max-size` dan `max-file` untuk mencegah
penggunaan disk yang tidak terbatas.
