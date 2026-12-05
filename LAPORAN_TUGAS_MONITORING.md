# LAPORAN P11
## Penerapan Monitoring Prometheus, Grafana, cAdvisor, dan Node Exporter

### Identitas

| Keterangan | Isi |
|---|---|
| Nama | Muhammad Arief |
| NIM | 24/SV |
| Kelas | AA |
| Aplikasi | KasMuda Desa (`kepl-uts`) |
| Repository | <https://github.com/muhammadariefand/uts-pl-24-545740-sv-25748-v2> |

---

## 1. Ringkasan Implementasi

Seluruh komponen monitoring dijalankan berdampingan dengan layanan aplikasi (`db`, `backend`, `frontend`) melalui satu file [`docker-compose.yml`](docker-compose.yml):

| Komponen | Image (Versi Dikunci) | Peran |
|---|---|---|
| `prometheus` | `prom/prometheus:v2.53.0` | Menarik (scrape) metrik tiap 15 detik, menyimpan time-series di volume `prom-data`, dan mengevaluasi aturan alarm |
| `grafana` | `grafana/grafana:11.1.0-ubuntu` | Memvisualisasikan metrik Prometheus melalui dashboard yang di-provision otomatis |
| `cadvisor` | `gcr.io/cadvisor/cadvisor:v0.49.1` | Mengekspos metrik CPU dan memori container dari cgroup host |
| `node-exporter` | `prom/node-exporter:v1.8.1` | Mengekspos metrik sistem operasi/mesin (CPU, RAM, disk, jaringan) |
| `backend` (`/metrics`) | `kepl-uts-backend` (Laravel + FrankenPHP) | Mengekspos metrik aplikasi HTTP (`app_http_requests_total` dan `app_http_request_duration_seconds`) |

---

## 2. Instrumentasi `/metrics` pada Backend Laravel

1. Menginstal library resmi `promphp/prometheus_client_php` (`^2.15`) di `backend/composer.json`.
2. Membuat adapter penyimpanan [`backend/app/Metrics/FileStorage.php`](backend/app/Metrics/FileStorage.php) dengan file locking (`flock`) agar metrik persisten antar-request FrankenPHP tanpa memerlukan Redis atau APCu.
3. Membuat middleware [`backend/app/Http/Middleware/RecordPrometheusMetrics.php`](backend/app/Http/Middleware/RecordPrometheusMetrics.php) yang mencatat:
   - `app_http_requests_total` (Counter, label: `method`, `route`, `status`)
   - `app_http_request_duration_seconds` (Histogram, label: `method`, `route`)
   Label `route` menggunakan **pola route** (`$request->route()?->uri() ?? 'unmatched'`), bukan URL lengkap atau ID pengguna, untuk mencegah ledakan kardinalitas deret waktu (*time-series explosion*) di Prometheus.
4. Menambahkan endpoint `GET /metrics` melalui [`backend/app/Http/Controllers/MetricsController.php`](backend/app/Http/Controllers/MetricsController.php) dan [`backend/routes/web.php`](backend/routes/web.php).
5. Menambahkan feature test [`backend/tests/Feature/MetricsTest.php`](backend/tests/Feature/MetricsTest.php); seluruh test backend lulus (`9 passed, 25 assertions`).

---

## 3. Konfigurasi Prometheus & Verifikasi `/targets`

File [`prometheus.yml`](prometheus.yml) mengatur `scrape_interval: 15s`, `evaluation_interval: 15s`, memuat [`alerts.yml`](alerts.yml), dan menarik empat job menggunakan nama layanan Docker Compose:

- `job="prometheus"` -> `localhost:9090`
- `job="container"` -> `cadvisor:8080`
- `job="server"` -> `node-exporter:9100`
- `job="aplikasi"` -> `backend:8000/metrics`

Seluruh target terverifikasi berstatus **UP** pada `http://localhost:9090/targets`:

![Prometheus Targets UP](docs/screenshots/targets_up.png)

---

## 4. Dashboard Grafana & Provisioning

Dashboard disimpan sebagai kode (GitOps) di [`grafana/provisioning/dashboards/kasmuda-monitoring.json`](grafana/provisioning/dashboards/kasmuda-monitoring.json) bersama konfigurasi datasource [`grafana/provisioning/datasources/prometheus.yml`](grafana/provisioning/datasources/prometheus.yml) dan provider [`grafana/provisioning/dashboards/dashboards.yml`](grafana/provisioning/dashboards/dashboards.yml). Dengan provisioning ini, menjalankan `docker compose up` langsung memuat datasource Prometheus dan dashboard tanpa langkah klik manual.

Setiap panel diberi judul berupa **pertanyaan**, dilengkapi **satuan (unit)**, dan **garis ambang batas (threshold)**:

| Panel (Pertanyaan) | Query PromQL | Visualisasi | Unit & Ambang Batas |
|---|---|---|---|
| **Semua layanan hidup?** | `sum(up)` | Stat | `none`; merah < 3, kuning 3, hijau 4 |
| **Berapa persen permintaan yang gagal?** | `(sum(rate(app_http_requests_total{status=~"5.."}[5m])) / sum(rate(app_http_requests_total[5m]))) or vector(0)` | Stat | `Percent (0.0-1.0)`; merah >= 5% |
| **Berapa permintaan per detik saat ini?** | `sum(rate(app_http_requests_total[5m])) or vector(0)` | Stat | `requests/sec (reqps)` |
| **Berapa waktu tanggap p95 aplikasi?** | `histogram_quantile(0.95, sum(rate(app_http_request_duration_seconds_bucket[5m])) by (le)) or vector(0)` | Stat | `seconds (s)`; kuning >= 0.5s, merah >= 1s |
| **Container mana yang CPU-nya naik?** | `sum by (id) (rate(container_cpu_usage_seconds_total{id=~"/docker.*"}[5m]))` | Time series | `Percent (0.0-1.0)`; garis ambang merah 80% |
| **Ada container yang memorinya naik terus?** | `container_memory_usage_bytes{id=~"/docker.*"}` | Time series | `bytes (IEC)`; garis ambang merah 480 MiB |
| **Bagaimana laju permintaan per detik tiap endpoint?** | `sum by (method, route, status) (rate(app_http_requests_total[5m]))` | Time series | `requests/sec (reqps)` |
| **Layanan mana yang sedang UP atau DOWN?** | `up` | Stat | Value mapping: `1 -> UP` (hijau), `0 -> DOWN` (merah) |

Screenshot dashboard Grafana (`http://localhost:3001/d/kasmuda-monitoring`):

![Grafana Dashboard KasMuda Desa](docs/screenshots/grafana_dashboard.jpg)

---

## 5. Aturan Alarm & Pembuktian `FIRING`

Aturan alarm didefinisikan di [`alerts.yml`](alerts.yml):

1. **`LayananMati`**
   - Ekspresi: `up{job="aplikasi"} == 0`
   - Durasi tahan: `for: 2m` (mencegah false alarm akibat kedipan jaringan sesaat)
   - Severity: `kritis`
   - Anotasi `summary`: `"Aplikasi KasMuda Desa tidak dapat ditarik oleh Prometheus"`
   - Anotasi `action`: `"Jalankan: docker compose ps && docker compose logs --tail=100 backend"`
2. **`ErrorTinggi`**
   - Ekspresi: `sum(rate(app_http_requests_total{status=~"5.."}[5m])) / sum(rate(app_http_requests_total[5m])) > 0.05`
   - Durasi tahan: `for: 5m`
   - Severity: `peringatan`
   - Anotasi `action`: `"Periksa log backend dengan: docker compose logs --tail=100 backend"`

### Pengujian Alarm

Layanan `backend` dihentikan menggunakan `docker compose stop backend`, lalu status alarm dipantau melalui API dan UI Prometheus (`/alerts`). Setelah melewati `for: 2m`, status berubah dari `inactive` -> `pending` -> **`firing`**.

Screenshot halaman `/alerts` saat `LayananMati` berstatus **FIRING**:

![Prometheus Alerts FIRING](docs/screenshots/alerts_firing.png)

Setelah pembuktian selesai, layanan `backend` dinyalakan kembali dengan `docker compose start backend` hingga kembali berstatus `healthy` dan seluruh target kembali `UP`.

---

## 6. Keamanan Dasar

1. **Mengganti Password Admin Grafana**
   - Password bawaan Grafana (`admin/admin`) diganti melalui environment variable `GF_SECURITY_ADMIN_PASSWORD` pada [`docker-compose.yml`](docker-compose.yml) yang nilainya diambil dari file `.env` lokal (tidak di-commit ke repository; hanya template tanpa rahasia yang disimpan di [`.env.example`](.env.example)).
   - Pengujian `curl` dengan `admin:admin` menghasilkan HTTP `401 Unauthorized` (`Invalid username or password`).
   - **Mengapa ini penting**: Password default `admin/admin` adalah temuan paling sering pada pemindaian keamanan otomatis; siapa pun yang dapat menjangkau port Grafana dapat langsung masuk sebagai administrator, mengubah dashboard/datasource, atau membaca informasi sensitif mengenai infrastruktur.
2. **Pembatasan Akses Jaringan & Port**
   - Port Prometheus (`9090`) dan Grafana (`3000`/`3001`) diikat ke `127.0.0.1` (hanya dapat diakses dari host lokal, tidak terbuka ke `0.0.0.0`/internet).
3. **Penguncian Versi Image & Kardinalitas Label**
   - Seluruh image menggunakan tag versi spesifik (tanpa `latest`) untuk mencegah perubahan tak terduga saat deploy ulang.
   - Label metrik HTTP dibatasi pada kategori tetap (`method`, pola `route`, `status`) agar memori Prometheus tetap stabil.
