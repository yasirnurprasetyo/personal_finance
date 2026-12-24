# DEVELOPMENT GUIDELINES — Personal Finance Accounting System

Dokumen ini menjadi acuan standar rekayasa perangkat lunak untuk seluruh pengembangan pada phase berikutnya.

---

## 1. Prinsip Dasar Pengembangan

1. **Backend sebagai Satu-Satunya Sumber Kebenaran (*Single Source of Truth*)**
   - Seluruh kalkulasi akuntansi, penentuan status jurnal, validasi saldo, dan penegakan periode tertutup hanya boleh dipercaya jika berasal dari backend Laravel.
   - Frontend hanya menangani penyajian UI, validasi bentuk form awal, dan pemformatan tampilan.
2. **Strict Workspace Isolation**
   - Setiap query, mutasi, dan endpoint berorientasi data keuangan wajib memverifikasi kepemilikan/keanggotaan `workspace_id`.
3. **Lokalisasi Konsisten**
   - Seluruh antarmuka, label formulir, pesan kesalahan untuk pengguna akhir, dan dokumen laporan menggunakan **Bahasa Indonesia**.
   - Seluruh operasi tanggal bisnis dan pelaporan mengacu pada zona waktu **`Asia/Jakarta`**, dan mata uang sistem adalah **IDR**.

---

## 2. Panduan Frontend (`apps/web`)

### Konvensi TypeScript & Next.js
- Aktifkan `"strict": true` di `tsconfig.json`; hindari penggunaan `any` dan non-null assertion (`!`) tanpa pengaman runtime.
- Gunakan **Next.js App Router** dengan pemisahan yang jelas antara *Server Components* (untuk shell layout/routing) dan *Client Components* (`'use client'`) untuk form interaktif, TanStack Query hooks, serta grafik Recharts.
- Gunakan **pnpm** secara eksklusif untuk manajemen dependensi dan menjalankan skrip (`pnpm lint`, `pnpm typecheck`, `pnpm build`).

### Pola Komunikasi API & State
- Bungkus seluruh akses REST API dalam modul client terpusat yang secara otomatis:
  - Menyertakan `credentials: 'include'` agar cookie sesi Sanctum dan CSRF dikirim.
  - Mengelola pengambilan `/sanctum/csrf-cookie` dan penyertaan header `X-XSRF-TOKEN`.
  - Mengirim header `Idempotency-Key` (UUID v4 baru per intensi submit) pada operasi mutasi transaksi dan jurnal.
- Gunakan **TanStack Query** dengan struktur *query keys* yang menyertakan `workspaceId` (contoh: `['workspaces', workspaceId, 'accounts']`) agar cache tidak pernah tercampur antar workspace saat pengguna berpindah workspace.
- Gunakan **React Hook Form + Zod** untuk validasi bentuk masukan klien (misalnya format nominal positif, field wajib diisi), dan petakan error `422` dari Laravel Form Request langsung ke field formulir terkait.

### Pemformatan IDR & Zona Waktu
- Gunakan helper terpusat berbasis `Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', ... })` untuk menampilkan nominal uang.
- Gunakan helper tanggal terpusat dengan zona waktu `Asia/Jakarta` agar tampilan tidak bergantung pada zona waktu perangkat pengguna.

---

## 3. Panduan Backend (`apps/api`)

### Struktur Modular Monolith & Layering
- Organisasikan domain ke dalam modul-modul yang jelas (Auth, Workspace, ChartOfAccounts, AccountingEngine, Transactions, PeriodClosing, Reporting, AuditTrail).
- Terapkan alur tanggung jawab yang bersih pada setiap request:
  1. **Route & Middleware**: Autentikasi (`auth:sanctum`), resolusi & verifikasi keanggotaan workspace.
  2. **Form Request**: Validasi struktur input, tipe data, aturan dasar, dan pesan validasi berbahasa Indonesia.
  3. **Controller**: Tipis (*thin controller*), memanggil Policy/Gate otorisasi lalu mendelegasikan ke Service/Action layer, dan mengembalikan API Resource yang terstandar.
  4. **Service / Action (Domain Layer)**: Menjalankan business logic, orkestrasi Accounting Engine, transaksi database, dan pencatatan audit log.
  5. **Eloquent Model**: Definisi relasi, casting (`decimal` / UUID), dan scope dasar; hindari menaruh logika transaksi lintas-model yang kompleks di dalam controller.

### Aturan Penulisan Kode & Kualitas
- Seluruh kode PHP mengikuti standar PSR-12/Laravel melalui **Laravel Pint**.
- Seluruh kode harus lolos analisis statis **Larastan** tanpa error atau suppression sembarangan.
- Setiap fitur domain, terutama validasi akuntansi, otorisasi workspace, dan edge case transaksi, wajib memiliki automated test menggunakan **Pest**.

---

## 4. Aturan Implementasi Akuntansi & Database (Wajib Dipatuhi pada Phase Implementasi)

1. **Gunakan `DB::transaction` untuk Setiap Posting Jurnal**
   - Seluruh operasi yang membuat atau memposting jurnal, memperbarui status/referensi transaksi, mencatat kunci idempotency, dan menulis audit trail harus berada dalam satu blok `DB::transaction`.
2. **Dilarang `FLOAT` / Arithmetic Floating-Point**
   - Pada migrasi PostgreSQL, gunakan tipe `NUMERIC` (misalnya `NUMERIC(18, 2)` atau `NUMERIC(19, 4)` secara seragam).
   - Di PHP, hindari operasi aritmatika `float` untuk menjumlahkan atau membandingkan debit/kredit; gunakan ekstensi presisi desimal (`bcmath` / library desimal presisi tetap atau representasi unit terkecil yang konsisten dengan skala `NUMERIC`) sehingga `total_debit === total_credit` bersifat eksak.
3. **Imutabilitas & Reversal**
   - Tidak boleh ada endpoint atau method service yang melakukan `UPDATE` atau `DELETE` pada record jurnal yang sudah berstatus `posted`.
   - Koreksi wajib memanggil alur *Reversal Journal* yang menghasilkan jurnal pembalik berlawanan serta menyimpan referensi `reversed_journal_id` (atau relasi padanannya).
4. **Idempotency Guard**
   - Mutasi transaksi dan posting jurnal wajib memeriksa `Idempotency-Key` yang terikat pada `(workspace_id, user_id, endpoint)` sebelum memproses mutasi baru.
5. **Period Closing Guard**
   - Accounting Engine wajib memeriksa status periode akuntansi untuk `transaction_date` (dalam zona waktu `Asia/Jakarta`) di dalam workspace terkait; tolak seluruh posting/reversal jika periode berstatus `closed`.
6. **Audit Trail Wajib**
   - Setiap operasi posting, reversal, perubahan CoA, perubahan anggota workspace, dan pembukaan/penutupan periode wajib menghasilkan entri audit log.
7. **UUID & Constraints**
   - Seluruh tabel utama menggunakan kolom `uuid` sebagai primary key, foreign key eksplisit, dan `CHECK` constraint pada kolom nominal (`>= 0`).
   - Pastikan seluruh query tabel bertenant siap bekerja selaras dengan kebijakan **PostgreSQL Row Level Security (RLS)**.

---

## 5. Alur Kerja Git, Pull Request & Quality Gates

### Konvensi Branch & Commit
- Gunakan branch utama yang terlindungi (`main`) dan buat branch fitur/perbaikan berawalan jelas, misalnya:
  - `feat/<modul>-<ringkasan>`
  - `fix/<modul>-<ringkasan>`
  - `docs/<ringkasan>`
  - `chore/<ringkasan>`
- Gunakan pesan commit yang jelas dan deskriptif (disarankan mengikuti konvensi *Conventional Commits*, misalnya `feat(accounting): tambah validasi keseimbangan debit kredit`).

### Quality Gates Sebelum Merge (CI/CD GitHub Actions)
Setiap Pull Request harus melewati seluruh pemeriksaan otomatis berikut sebelum dapat di-merge:
1. **Frontend (`apps/web`)**:
   - Linting (`pnpm lint`)
   - Type checking (`pnpm typecheck` / `tsc --noEmit`)
   - Production build (`pnpm build`)
   - Security audit (`pnpm audit`)
2. **Backend (`apps/api`)**:
   - Code formatting check (`./vendor/bin/pint --test`)
   - Static analysis (`./vendor/bin/phpstan analyse` via Larastan)
   - Automated test suite (`./vendor/bin/pest`)
   - Security audit (`composer audit`)

---

## 6. Standar Lingkungan Lokal & Keamanan

- Seluruh service pengembangan lokal dijalankan secara konsisten melalui **Docker Compose** (PostgreSQL, PHP/Laravel, Node/Next.js, Redis jika dibutuhkan).
- File konfigurasi sensitif (`.env`, kredensial database, kunci aplikasi, DSN Sentry, kredensial S3) **dilarang keras** di-commit ke Git. Sediakan hanya file templat `.env.example`.
- Gunakan zona waktu `Asia/Jakarta` pada konfigurasi aplikasi Laravel (`config/app.php`) dan pastikan konsistensi parsing tanggal di PostgreSQL.

---

## 7. Pedoman Modul Budget & Savings Goals (Phase 8B)

- **Realisasi Budget**: Selalu dihitung dinamis dari `financial_transactions` bertipe `EXPENSE` berstatus `POSTED` dengan jurnal tidak direversal dalam rentang `[start_date, end_date]` menggunakan `bcmath` (dilarang menyimpan atau mengedit `actual` secara manual, serta dilarang membuat dua budget `ACTIVE` dengan kategori dan rentang tanggal tumpang tindih).
- **Kontribusi Target Tabungan**: Pencatatan kontribusi tidak pernah menghasilkan jurnal akuntansi baru; jika terhubung ke `transfer_transaction_id`, gunakan indeks parsial unik untuk mencegah pemakaian ulang transfer yang sama dan sinkronkan pembatalan otomatis saat jurnal transfer dibalikkan di Phase 6C.
- **Audit & Isolasi**: Seluruh mutasi budget, item budget, savings goal, dan kontribusi wajib terikat `workspace_id`, melewati `BudgetPolicy`/`SavingsGoalPolicy`, dan menulis audit append-only tanpa menghapus histori kontribusi atau budget aktif/tertutup secara fisik.
