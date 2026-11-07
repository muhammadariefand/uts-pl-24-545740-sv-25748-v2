# LAPORAN P10
## Log Terstruktur, Endpoint Health, dan Docker Compose Healthcheck

### Identitas

| Keterangan | Isi |
|---|---|
| Nama | Muhammad Arief |
| NIM | 24/SV |
| Kelas | AA |
| Repository | <https://github.com/muhammadariefand/uts-pl-24-545740-sv-25748-v2> |
| Branch | `feature/dockerfiles` |

> Pengujian dilakukan pada 7 November 2026. Password, token, cookie, email,
> dan data pribadi tidak dicantumkan dalam laporan maupun log aplikasi.

## 1. Ringkasan Implementasi

Perubahan diterapkan pada aplikasi KasMuda Desa yang terdiri dari Laravel,
MySQL, FrankenPHP, Nginx, dan Docker Compose.

| Butir tugas | Implementasi |
|---|---|
| Log ke stdout | Channel Laravel `stdout` dengan `php://stdout` dan JSON formatter |
| Log terstruktur | Event login, transaksi, validasi, database gagal, dan cache gagal |
| Endpoint `/health` | Memeriksa database dan cache secara nyata |
| Status HTTP | `200` jika seluruh dependency sehat, `503` jika ada yang gagal |
| Healthcheck Compose | Memanggil endpoint `/health` dan membaca status HTTP |
| Rotasi log | `json-file`, `max-size: 10m`, `max-file: 3` |

## 2. Konfigurasi Log ke stdout

File yang diubah: `backend/config/logging.php`.

```php
'stdout' => [
    'driver' => 'monolog',
    'level' => env('LOG_LEVEL', 'debug'),
    'handler' => StreamHandler::class,
    'handler_with' => [
        'stream' => 'php://stdout',
    ],
    'formatter' => env(
        'LOG_STDOUT_FORMATTER',
        Monolog\Formatter\JsonFormatter::class
    ),
    'processors' => [PsrLogMessageProcessor::class],
],
```

Environment utama:

```env
LOG_CHANNEL=stdout
LOG_LEVEL=info
LOG_STDOUT_FORMATTER=Monolog\Formatter\JsonFormatter
```

Log dapat dibaca dari output container:

```powershell
docker compose logs backend
```

Contoh output startup dari pengujian:

```text
backend-1 | {"level":"info","logger":"frankenphp","msg":"FrankenPHP started"}
backend-1 | {"level":"info","msg":"Caddy serving PHP app on :8000"}
```

Dengan demikian log tidak bergantung pada file log di dalam container.

## 3. Log Terstruktur dan Konteks

Setiap event memakai nama event yang jelas dan konteks yang menjelaskan
pelaku, aktivitas, serta alasan atau detail kejadian.

### 3.1 Data berhasil disimpan

```json
{
  "message": "transaction.created",
  "context": {
    "actor": "user",
    "user_id": 1,
    "transaction_id": 1,
    "type": "income",
    "amount": 250000,
    "transaction_date": "2026-10-20T00:00:00+00:00"
  },
  "level_name": "INFO"
}
```

Alasan: penyimpanan transaksi adalah alur penting yang perlu ditelusuri untuk
mengetahui siapa yang melakukan aktivitas dan data transaksi yang berhasil
dibuat.

### 3.2 Validasi gagal

```json
{
  "message": "transaction.validation_failed",
  "context": {
    "actor": "user",
    "user_id": 1,
    "action": "create",
    "reason": "request validation failed",
    "errors": {
      "type": ["validation.in"],
      "title": ["validation.required"],
      "amount": ["validation.min.numeric"]
    }
  },
  "level_name": "WARNING"
}
```

Alasan: validasi gagal merupakan kondisi yang perlu diketahui untuk diagnosis
request yang ditolak, tetapi bukan kegagalan server sehingga level yang dipakai
adalah `WARNING`.

### 3.3 Database dan cache gagal

```json
{
  "message": "health.database_failed",
  "context": {
    "actor": "healthcheck",
    "component": "database",
    "reason": "Database TCP check failed",
    "exception": "RuntimeException"
  },
  "level_name": "ERROR"
}
```

```json
{
  "message": "health.cache_failed",
  "context": {
    "actor": "healthcheck",
    "component": "cache",
    "reason": "database dependency is unavailable"
  },
  "level_name": "ERROR"
}
```

Alasan: database dan cache merupakan dependency utama aplikasi. Kegagalannya
berdampak pada kesehatan service sehingga level yang dipakai adalah `ERROR`.

Login berhasil dan gagal juga dicatat. Log autentikasi hanya menggunakan
`actor`, `user_id` bila tersedia, dan alasan; email, password, token, serta
data pribadi tidak ditulis.

## 4. Endpoint `/health`

Route:

```php
Route::get('/health', HealthController::class);
```

Endpoint melakukan pemeriksaan berikut:

1. Membuka koneksi database.
2. Memastikan koneksi TCP database tersedia.
3. Menjalankan query `SELECT 1`.
4. Menulis nilai sementara ke cache.
5. Membaca kembali nilai cache.
6. Menghapus nilai sementara dari cache.

Respons sehat:

```text
$ curl.exe -s http://localhost:8000/health
{"status":"healthy","checks":{"database":{"status":"up"},"cache":{"status":"up"}}}
HTTP status: 200
```

Respons tidak sehat saat database dimatikan:

```text
$ curl.exe -s -i http://localhost:8000/health
HTTP/1.1 503 Service Unavailable
{"status":"unhealthy","checks":{"database":{"status":"down"},"cache":{"status":"down"}}}
```

Respons menyebutkan komponen bermasalah melalui `checks.database` dan
`checks.cache`.

## 5. Healthcheck Docker Compose

Konfigurasi backend pada `docker-compose.yml`:

```yaml
healthcheck:
  test:
    - CMD-SHELL
    - >-
      php -r '$$context = stream_context_create(["http" => ["ignore_errors" => true]]);
      @file_get_contents("http://127.0.0.1:8000/health");
      $$status = $$http_response_header[0] ?? "";
      exit(str_contains($$status, " 200 ") ? 0 : 1);'
  interval: 10s
  timeout: 5s
  retries: 3
  start_period: 30s
```

Healthcheck database juga dikonfigurasi dengan interval, timeout, retries, dan
start period:

```yaml
interval: 5s
timeout: 5s
retries: 20
start_period: 20s
```

### 5.1 Kondisi sehat

```text
$ docker compose ps
NAME                  SERVICE    STATUS
kepl-uts-backend-1    backend    Up (healthy)
kepl-uts-db-1         db         Up (healthy)
kepl-uts-frontend-1   frontend   Up
```

### 5.2 Database dihentikan dengan sengaja

Perintah:

```powershell
docker compose stop db
```

Setelah interval healthcheck terlewati:

```text
$ docker compose ps
NAME                  SERVICE    STATUS
kepl-uts-backend-1    backend    Up (unhealthy)
kepl-uts-frontend-1   frontend   Up
```

Log backend mencatat penyebab:

```text
backend-1 | {"message":"health.database_failed","context":{"actor":"healthcheck","component":"database","reason":"Database TCP check failed","exception":"RuntimeException"},"level_name":"ERROR"}
backend-1 | {"message":"health.cache_failed","context":{"actor":"healthcheck","component":"cache","reason":"database dependency is unavailable"},"level_name":"ERROR"}
```

### 5.3 Database dinyalakan kembali

Perintah:

```powershell
docker compose start db
```

Setelah database dan healthcheck pulih:

```text
$ docker compose ps
NAME                  SERVICE    STATUS
kepl-uts-backend-1    backend    Up (healthy)
kepl-uts-db-1         db         Up (healthy)
kepl-uts-frontend-1   frontend   Up
```

Endpoint kembali memberikan:

```json
{
  "status": "healthy",
  "checks": {
    "database": {"status": "up"},
    "cache": {"status": "up"}
  }
}
```

## 6. Pembatasan Ukuran Log

Semua service (`db`, `backend`, dan `frontend`) memakai:

```yaml
logging:
  driver: json-file
  options:
    max-size: "10m"
    max-file: "3"
```

Verifikasi aktual:

```text
$ docker inspect --format '{{json .HostConfig.LogConfig}}' kepl-uts-backend-1
{"Type":"json-file","Config":{"max-file":"3","max-size":"10m"}}
```

Artinya setiap file log dibatasi 10 MB dan Docker menyimpan maksimal tiga file
log melalui rotasi.

## 7. Pengujian Otomatis

```text
$ cd backend
$ php artisan test
PASS: 8 tests, 19 assertions
```

Pengujian mencakup endpoint sehat dan endpoint dengan database tidak tersedia.
Konfigurasi Compose juga berhasil divalidasi dengan:

```powershell
docker compose config --quiet
```

## 8. Kesimpulan

Keenam butir tugas telah diterapkan dan diverifikasi:

1. Log Laravel keluar melalui stdout dan terlihat pada `docker compose logs`.
2. Terdapat lebih dari tiga log terstruktur dengan konteks dan level yang sesuai.
3. `/health` memeriksa database dan cache, serta mengembalikan 200/503.
4. Healthcheck Compose memiliki interval, timeout, retries, dan start period.
5. Status terbukti berubah `healthy -> unhealthy -> healthy` saat database
   dimatikan dan dinyalakan kembali.
6. Ukuran log dibatasi dengan `max-size` dan `max-file`.

Commit implementasi dan laporan:

```text
f5a48fd style: format stdout log formatter clearly
2cae376 feat: complete logging and healthcheck submission
```
