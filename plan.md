# Rencana Implementasi Fitur Kategori Kas (`plan.md`)

Setiap langkah di bawah ini bersifat independen, memiliki kriteria selesai yang jelas, dan dikerjakan dalam **satu commit** secara berurutan:

1. **Langkah 1 — Spesifikasi, ERD, Kontrak OpenAPI, dan Rencana Kerja**
   - Menulis `PRD.md`, `erd.md`, `openapi.yaml`, dan `plan.md`.
   - *Selesai jika:* Keempat dokumen lengkap, konsisten, dan `PRD.md` memuat 4 bagian wajib termasuk aturan bisnis non-trivial.

2. **Langkah 2 — Migrasi Database**
   - Menambahkan migrasi tabel `categories` (dengan FK `user_id` dan `unique(user_id, name)`) serta kolom `category_id` (nullable FK) pada tabel `transactions`.
   - *Selesai jika:* `php artisan migrate:fresh --seed` dan test lama tetap lulus tanpa error skema.

3. **Langkah 3 — Penulisan Tes Acceptance Criteria (TDD Merah)**
   - Menulis `backend/tests/Feature/CategoryApiTest.php` untuk menguji pembuatan kategori, batas maksimal 5 kategori (`422`), nama duplikat (`422`), proteksi hapus kategori terpakai (`422`), dan isolasi kepemilikan (`404`/`422`).
   - *Selesai jika:* File tes ter-commit sebelum kode implementasi dan `php artisan test --filter CategoryApiTest` terbukti gagal (**merah**).

4. **Langkah 4 — Implementasi Backend (Model, Controller, Validasi, Route)**
   - Membuat model `Category`, memperbarui relasi `User` dan `Transaction`, membuat `CategoryController`, memperbarui `TransactionController` untuk `category_id`, serta mendaftarkan route `/api/categories`.
   - *Selesai jika:* `php artisan test` lulus seluruhnya (**hijau**) tanpa mengubah `CategoryApiTest.php`.

5. **Langkah 5 — Integrasi Frontend dan Verifikasi Docker Compose**
   - Menambahkan pengelolaan kategori dan pilihan kategori transaksi pada `frontend/src/views/TransactionsView.vue`, lalu menjalankan aplikasi melalui `docker compose`.
   - *Selesai jika:* Fitur tambah/hapus kategori dan penautan kategori pada transaksi bekerja dari antarmuka web melalui `docker compose`.
