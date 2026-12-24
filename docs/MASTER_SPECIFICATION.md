# MASTER SPECIFICATION — Personal Finance Accounting System

## 1. Ringkasan Proyek

**Personal Finance Accounting System** adalah aplikasi pencatatan dan akuntansi keuangan personal berbasis web yang dirancang menggunakan metode **double-entry accounting** dengan standar integritas data akuntansi yang ketat. Aplikasi ini mendukung penggunaan **multi-user** dan **multi-workspace keuangan**, sehingga satu pengguna dapat mengelola maupun berkolaborasi dalam beberapa ruang kerja keuangan yang terisolasi secara penuh.

### Karakteristik Inti Sistem
- **Lingkup**: Keuangan personal (individu, keluarga, atau entitas keuangan pribadi terpisah per workspace).
- **Model Pengguna**: Multi-user dengan manajemen keanggotaan dan peran per workspace.
- **Model Ruang Kerja**: Multi-workspace dengan isolasi data keuangan secara menyeluruh.
- **Metode Pencatatan**: Double-entry accounting (setiap transaksi menghasilkan jurnal berpasangan debit dan kredit yang seimbang).
- **Jenis Pencatatan**: Pemasukan, pengeluaran, transfer antar akun, dan jurnal umum (*general journal*).
- **Mata Uang**: IDR (Rupiah Indonesia) sebagai mata uang tunggal sistem.
- **Bahasa Antarmuka**: Bahasa Indonesia.
- **Zona Waktu**: `Asia/Jakarta` (WIB / UTC+7).

---

## 2. Ruang Lingkup Fungsional Utama (Target Implementasi Mendatang)

Dokumen ini menetapkan spesifikasi ruang lingkup fungsional yang akan dibangun secara bertahap pada phase selanjutnya:

1. **Manajemen Akun Pengguna & Autentikasi**
   - Registrasi, login, logout, dan pengelolaan profil pengguna.
   - Autentikasi SPA berbasis cookie/sesi menggunakan Laravel Sanctum.
2. **Manajemen Workspace Keuangan**
   - Pembuatan dan pengelolaan beberapa workspace oleh pengguna.
   - Pengelolaan anggota workspace dan hak akses berbasis peran (*role-based access control*).
   - Perpindahan konteks workspace aktif secara aman.
3. **Bagan Akun (*Chart of Accounts / CoA*)**
   - Struktur akun akuntansi per workspace (Aset, Liabilitas, Ekuitas, Pendapatan, Beban) dengan saldo normal masing-masing.
   - Mendukung akun kas/bank/dompet digital, piutang/utang personal, kategori pemasukan, dan kategori pengeluaran.
4. **Pencatatan Transaksi & Jurnal**
   - **Pemasukan**: Mencatat penerimaan dana ke akun aset dari akun pendapatan.
   - **Pengeluaran**: Mencatat keluarnya dana dari akun aset/liabilitas ke akun beban.
   - **Transfer**: Perpindahan dana antar akun aset/liabilitas dalam workspace yang sama tanpa memengaruhi laba/rugi.
   - **Jurnal Umum**: Pencatatan jurnal multi-baris secara langsung untuk penyesuaian, saldo awal, atau koreksi.
5. **Accounting Engine & Siklus Jurnal**
   - Validasi keseimbangan debit dan kredit sebelum posting.
   - Manajemen status jurnal (misalnya *draft*, *posted*, *reversed*).
   - Mekanisme *reversal journal* untuk koreksi jurnal yang sudah diposting.
6. **Penutupan Periode Keuangan (*Financial Period Closing*)**
   - Penetapan dan penutupan periode akuntansi (bulanan/tahunan) per workspace.
   - Penguncian transaksi agar periode tertutup tidak dapat dimodifikasi secara tidak sah.
7. **Pelaporan Keuangan & Ringkasan**
   - Buku Besar (*General Ledger*), Neraca Saldo (*Trial Balance*), Laporan Laba Rugi (*Income Statement* / Arus Pemasukan vs Pengeluaran), Neraca (*Balance Sheet*), dan analitik ringkasan.
8. **Jejak Audit (*Audit Trail*)**
   - Pencatatan riwayat aktivitas penting untuk keperluan pelacakan, akuntabilitas, dan keamanan.

---

## 3. Standar Akuntansi & Integritas Data (Ketentuan Wajib)

Seluruh implementasi Accounting Engine, database, dan REST API pada phase selanjutnya **wajib** mematuhi standar akuntansi berikut:

1. **Double-Entry Accounting**
   - Setiap pencatatan transaksi keuangan harus diterjemahkan ke dalam entri jurnal yang memiliki minimal dua baris akun (debit dan kredit).
   - Frontend tidak boleh membentuk atau memvalidasi keseimbangan jurnal sebagai sumber kebenaran; seluruh proses pembentukan dan validasi jurnal berada di Backend (Laravel Accounting Engine).
2. **Keseimbangan Debit dan Kredit**
   - Total nominal debit **harus sama persis** dengan total nominal kredit (`SUM(debit) = SUM(credit)`) untuk setiap jurnal sebelum dapat diposting.
   - Jurnal dengan total nominal nol atau baris tidak valid harus ditolak.
3. **Atomic Journal Posting**
   - Proses posting jurnal (pembuatan header jurnal, baris jurnal, pembaruan saldo/status terkait, dan pencatatan audit log) harus berjalan di dalam satu **database transaction** (`DB::transaction`) yang bersifat *atomic* (berhasil seluruhnya atau batal seluruhnya).
4. **Imutabilitas Jurnal *Posted***
   - Jurnal yang telah berstatus *posted* **tidak boleh diubah (`UPDATE`) maupun dihapus (`DELETE`) secara langsung**, baik melalui API maupun layer aplikasi.
5. **Koreksi Menggunakan *Reversal Journal***
   - Setiap kesalahan pada jurnal yang telah berstatus *posted* hanya dapat dikoreksi dengan membuat **reversal journal** (jurnal pembalik dengan nilai debit dan kredit yang dibalik) dan, jika diperlukan, diikuti dengan pembuatan jurnal baru yang benar.
   - Jurnal asal dan jurnal pembalik harus memiliki relasi referensi yang jelas demi keterlacakan audit.
6. **Presisi Nominal Keuangan (`NUMERIC`)**
   - Tidak boleh menggunakan tipe bilangan pecahan biner (`FLOAT`, `DOUBLE`, `REAL`, atau `number` IEEE-754 untuk kalkulasi akuntansi) sebagai representasi penyimpanan maupun perhitungan inti.
   - Database PostgreSQL **wajib** menggunakan tipe data `NUMERIC` dengan skala presisi tetap yang sesuai untuk mata uang IDR (misalnya `NUMERIC(18, 2)` atau `NUMERIC(19, 4)` yang ditetapkan konsisten di seluruh tabel keuangan).
   - Pertukaran nominal melalui REST API dilakukan secara presisi (string desimal tervalidasi atau representasi presisi tinggi yang disepakati) agar tidak terjadi *rounding drift*.
7. **Mekanisme Idempotency**
   - Endpoint mutasi keuangan (pembuatan/posting transaksi dan jurnal) **wajib** mendukung mekanisme *idempotency* (misalnya melalui header `Idempotency-Key` yang disimpan dan divalidasi per workspace/pengguna) untuk mencegah posting ganda akibat *retry* jaringan atau klik ganda.
8. **Isolasi & Keterikatan Workspace**
   - Setiap data keuangan (akun CoA, transaksi, jurnal, baris jurnal, periode akuntansi, audit trail) **wajib** terikat pada satu `workspace_id`.
   - Tidak boleh ada pencatatan lintas workspace dalam satu jurnal yang sama.
9. **Audit Trail Aktivitas Penting**
   - Setiap aktivitas kritikal — termasuk autentikasi, perubahan anggota/role workspace, perubahan CoA, posting jurnal, pembuatan reversal journal, serta pembukaan/penutupan periode keuangan — harus dicatat dalam audit trail secara *append-only* dengan informasi aktor, waktu (`Asia/Jakarta` / UTC), target entitas, dan metadata perubahan.
10. **Perlindungan *Financial Period Closing***
    - Sistem wajib memblokir posting transaksi, posting jurnal baru, maupun reversal yang bertanggal masuk ke dalam periode akuntansi yang telah berstatus *closed* (*locked*).
    - Pembukaan kembali periode (*reopen*), jika diizinkan oleh kebijakan workspace, hanya boleh dilakukan oleh peran berwenang dan wajib tercatat di audit trail.

---

## 4. Standar Non-Fungsional

- **Bahasa & Lokalisasi**:
  - Seluruh label UI, pesan validasi yang ditampilkan ke pengguna, dan format pelaporan menggunakan Bahasa Indonesia (`id-ID`).
  - Format mata uang menggunakan standar IDR (`Rp`) tanpa mengorbankan presisi penyimpanan di backend.
  - Zona waktu operasional bisnis menggunakan `Asia/Jakarta` (WIB). Database menyimpan timestamp secara konsisten dengan informasi zona waktu (`TIMESTAMPTZ`), dan batas tanggal transaksi/periode dievaluasi pada zona waktu `Asia/Jakarta`.
- **Keamanan**:
  - Autentikasi stateful SPA via Laravel Sanctum dengan proteksi CSRF dan cookie HTTP-only.
  - Otorisasi berbasis Laravel Policies dan Gates di setiap aksi API.
  - Isolasi multi-tenant berbasis `workspace_id` yang diperkuat oleh PostgreSQL Row Level Security (RLS) sebagai lapisan keamanan tambahan.
- **Kualitas & Reliabilitas**:
  - TypeScript *strict mode* di frontend; Larastan dan Pest di backend.
  - Observabilitas error menggunakan Sentry; antrean/cache menggunakan Redis bila diperlukan; pencadangan database otomatis secara berkala.

---

## 5. Roadmap Phase Pengembangan

Pengembangan sistem dilaksanakan secara terstruktur dalam phase berikut:

| Phase | Nama Phase | Fokus & Deliverables Utama |
| :--- | :--- | :--- |
| **Phase 1A** | **Fondasi & Perencanaan Arsitektur** *(Saat Ini)* | Pemeriksaan kondisi awal workspace, penetapan arsitektur terpisah (Next.js + Laravel Modular Monolith), penetapan stack teknologi, penyusunan dokumentasi fondasi (`MASTER_SPECIFICATION.md`, `ARCHITECTURE.md`, `TECH_STACK.md`, `DEVELOPMENT_GUIDELINES.md`). |
| **Phase 1B** | **Inisialisasi Repository & Infrastruktur Lokal** | Pembuatan struktur direktori `apps/web`, `apps/api`, `infrastructure/docker`, `.github/workflows`, `docker-compose.yml`, konfigurasi dasar Next.js & Laravel 13, setup PostgreSQL, linting/formatting/static analysis, dan pipeline CI dasar. |
| **Phase 2** | **Autentikasi, Multi-User & Workspace** | Implementasi Laravel Sanctum SPA auth, skema user & workspace dengan UUID, keanggotaan & role, Laravel Policies/Gates, PostgreSQL RLS baseline, serta halaman auth dan manajemen workspace di Next.js. |
| **Phase 3** | **Chart of Accounts & Accounting Engine** | Implementasi modul CoA (default template IDR/Indonesia & kustomisasi), skema jurnal & baris jurnal (`NUMERIC`), Accounting Engine atomic posting, validasi debit=kredit, idempotency, imutabilitas jurnal, mekanisme reversal, dan unit/feature tests dengan Pest. |
| **Phase 4** | **Transaksi Keuangan Inti** | Implementasi endpoint dan UI untuk Pencatatan Pemasukan, Pengeluaran, Transfer antar akun, dan Jurnal Umum, lengkap dengan filter, pencarian, dan integrasi TanStack Query + React Hook Form + Zod. |
| **Phase 5** | **Laporan Keuangan, Period Closing & Audit Trail** | Implementasi Buku Besar, Neraca Saldo, Laba Rugi, Neraca, grafik analitik Recharts, fitur Financial Period Closing & proteksi periode terkunci, serta tampilan Audit Trail. |
| **Phase 6** | **Hardening, Observabilitas & Deployment** | Integrasi Sentry, Redis (cache/queue bila diperlukan), S3-compatible object storage (bila dibutuhkan untuk lampiran bukti transaksi), automated database backup, security audit, dan kesiapan produksi. |
| **Phase 8A & 8B** | **Aset, Kewajiban, Budget & Savings Goals Backend** | Pengelolaan aset non-kas & kewajiban terintegrasi jurnal (Phase 8A), serta Budget, Budget Items (`EXPENSE` anti-overlap), perhitungan Realisasi Budget dari transaksi `EXPENSE POSTED`, dan Savings Goals beserta kontribusi non-jurnal & sinkronisasi reversal transfer (Phase 8B). |
