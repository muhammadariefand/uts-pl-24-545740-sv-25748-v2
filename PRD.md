# PRD — Kategori Kas (`categories`)

## 1. Masalah
Saat ini seluruh transaksi pada **KasMuda Desa** hanya memiliki judul, deskripsi, tipe (`income`/`expense`), jumlah, dan tanggal. Pengurus kas kesulitan mengelompokkan pemasukan dan pengeluaran berdasarkan pos kegiatan (misalnya *Iuran Bulanan*, *Konsumsi Rapat*, atau *Perlengkapan Desa*) tanpa mengetik ulang label secara bebas dan tidak konsisten.

## 2. Penggunanya Siapa
- **Pengurus / Bendahara Kas Muda-Mudi Desa** yang sudah terautentikasi menggunakan token Sanctum pada aplikasi web KasMuda Desa maupun API.

## 3. Out of Scope
- Sub-kategori bertingkat (parent/child category).
- Berbagi kategori antar-user (setiap kategori bersifat privat milik masing-masing user).
- Laporan rekapitulasi PDF/Excel per kategori atau grafik analitik kategori.
- Fitur edit/rename kategori yang sudah ada (cukup buat, lihat, dan hapus).

## 4. Acceptance Criteria
1. **Kuota Maksimal Kategori (Aturan Bisnis):** Setiap user hanya boleh memiliki maksimal **5 kategori**. Permintaan `POST /api/categories` ke-6 dari user yang sama harus ditolak dengan status `422 Unprocessable Entity` beserta pesan validasi yang jelas.
2. **Keunikan Nama Kategori per User:** User tidak boleh membuat dua kategori dengan nama yang sama (`unique(user_id, name)`). Permintaan duplikat harus ditolak dengan status `422 Unprocessable Entity`.
3. **Proteksi Hapus Kategori Terpakai (Aturan Bisnis):** Kategori yang masih dirujuk oleh minimal satu transaksi (`transactions.category_id`) tidak boleh dihapus. Permintaan `DELETE /api/categories/{id}` untuk kategori tersebut harus ditolak dengan status `422 Unprocessable Entity`, sedangkan kategori yang belum dipakai oleh transaksi mana pun berhasil dihapus dengan status `200 OK`.
4. **Isolasi Kepemilikan & Relasi Transaksi:** User hanya dapat melihat, menghapus, dan menautkan (`category_id`) kategori miliknya sendiri. Mengakses/menghapus kategori milik user lain mengembalikan `404 Not Found`, dan mengirim `category_id` milik user lain saat membuat transaksi ditolak `422 Unprocessable Entity`.
