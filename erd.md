# ERD — Fitur Kategori Kas (`categories`)

## Ringkasan Relasi
- Satu `users` memiliki banyak `categories` (`1:N`).
- Satu `categories` dapat dimiliki oleh banyak `transactions` (`1:N`, opsional / nullable).
- Menghapus `users` akan menghapus `categories` miliknya (`ON DELETE CASCADE`).
- Menghapus `categories` (jika diizinkan oleh aturan bisnis) akan mengosongkan `transactions.category_id` (`ON DELETE SET NULL`).

```text
+------------------+       1:N       +--------------------+       1:N       +----------------------+
|      users       |---------------->|     categories     |---------------->|     transactions     |
+------------------+                 +--------------------+                 +----------------------+
| id (PK)          |                 | id (PK)            |                 | id (PK)              |
| name             |                 | user_id (FK)       |                 | user_id (FK)         |
| email (UNIQUE)   |                 | name               |                 | category_id (FK,NULL)|
| password         |                 | type (enum)        |                 | type (enum)          |
| timestamps       |                 | timestamps         |                 | title                |
+------------------+                 +--------------------+                 | description (NULL)   |
                                     | UNIQUE(user_id,    |                 | amount               |
                                     |        name)       |                 | transaction_date     |
                                     +--------------------+                 | timestamps           |
                                                                            +----------------------+
```

## Detail Tabel

### 1. `categories`
| Kolom | Tipe | Constraint | Keterangan |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID kategori |
| `user_id` | `BIGINT UNSIGNED` | `NOT NULL`, `FOREIGN KEY -> users(id) ON DELETE CASCADE` | Pemilik kategori |
| `name` | `VARCHAR(100)` | `NOT NULL` | Nama kategori |
| `type` | `ENUM('income', 'expense')` | `NOT NULL` | Jenis kategori kas |
| `created_at` | `TIMESTAMP` | `NULLABLE` | Waktu dibuat |
| `updated_at` | `TIMESTAMP` | `NULLABLE` | Waktu diubah |

**Index & Constraint Unik:**
- `UNIQUE (user_id, name)` — menegakkan di level database bahwa satu user tidak boleh memiliki dua kategori dengan nama yang sama.

### 2. Perubahan pada `transactions`
| Kolom | Tipe | Constraint | Keterangan |
|---|---|---|---|
| `category_id` | `BIGINT UNSIGNED` | `NULLABLE`, `FOREIGN KEY -> categories(id) ON DELETE SET NULL` | Relasi opsional ke kategori |
