# TECH STACK — Personal Finance Accounting System

Dokumen ini menetapkan daftar final teknologi yang **wajib digunakan** pada proyek Personal Finance Accounting System. Tidak diperkenankan mengganti, menambah framework inti tandingan, atau menyimpang dari daftar ini tanpa persetujuan eksplisit.

---

## 1. Frontend (`apps/web`)

| Kategori | Teknologi | Keterangan & Peran |
| :--- | :--- | :--- |
| **Framework** | **Next.js (App Router)** | Framework utama aplikasi web, routing, layout, dan rendering sisi klien/server. |
| **UI Library** | **React** | Pustaka komponen antarmuka pengguna. |
| **Bahasa** | **TypeScript (`strict: true`)** | Penegakan keamanan tipe penuh pada seluruh kode frontend. |
| **Styling** | **Tailwind CSS** | Utility-first CSS framework untuk desain antarmuka yang konsisten. |
| **Component Kit** | **shadcn/ui** | Koleksi komponen UI aksesibel berbasis Tailwind CSS dan Radix UI. |
| **Server State & Data Fetching** | **TanStack Query** | Manajemen request API, caching, deduplikasi, pagination, dan mutasi ke Laravel REST API. |
| **Form Management** | **React Hook Form** | Pengelolaan state formulir yang performan untuk input transaksi dan jurnal. |
| **Schema Validation** | **Zod** | Validasi skema payload dan masukan formulir di sisi klien (UX validation). |
| **Data Visualization** | **Recharts** | Penyajian grafik arus kas, pemasukan vs pengeluaran, dan komposisi aset. |
| **Package Manager** | **pnpm** | Pengelola dependensi frontend yang cepat dan deterministik. |

---

## 2. Backend (`apps/api`)

| Kategori | Teknologi | Keterangan & Peran |
| :--- | :--- | :--- |
| **Framework** | **Laravel 13** | Framework utama backend dengan arsitektur **Modular Monolith**. |
| **Bahasa** | **PHP 8.3+** | Runtime PHP modern (8.3 atau versi lebih baru yang kompatibel dengan Laravel 13). |
| **API Paradigm** | **REST API** | Antarmuka komunikasi JSON terstruktur antara `apps/api` dan `apps/web`. |
| **ORM & Query** | **Eloquent ORM** | Abstraksi akses data PostgreSQL, relasi model, dan scope workspace. |
| **Input Validation** | **Laravel Form Request** | Validasi aturan input HTTP dan pesan error berbahasa Indonesia. |
| **Authorization** | **Laravel Policies & Gates** | Otorisasi berbasis hak akses pengguna dan peran di dalam workspace. |
| **Authentication** | **Laravel Sanctum** | Autentikasi SPA berbasis cookie/sesi stateful dengan proteksi CSRF. |
| **Testing** | **Pest** | Framework pengujian unit, integrasi, dan fitur akuntansi pada backend. |
| **Code Formatting** | **Laravel Pint** | Formatter standar kode PHP agar konsisten di seluruh tim. |
| **Static Analysis** | **Larastan** | Analisis statis berbasis PHPStan untuk Laravel guna menangkap bug tipe sejak dini. |
| **Package Manager** | **Composer** | Pengelola dependensi PHP/Laravel. |

---

## 3. Database

| Kategori | Teknologi / Standar | Keterangan & Peran |
| :--- | :--- | :--- |
| **RDBMS** | **PostgreSQL** | Database utama yang menjamin transaksi ACID dan konsistensi akuntansi. |
| **Schema Versioning** | **Laravel Migration** | Manajemen perubahan skema database secara terstruktur dan terversi. |
| **Primary Key** | **UUID** | Identitas utama seluruh entitas untuk keamanan multi-tenant dan pencegahan IDOR. |
| **Monetary Type** | **`NUMERIC`** | Tipe data desimal presisi eksak untuk seluruh nominal keuangan IDR. |
| **Integrity Enforcement** | **Foreign Keys & DB Constraints** | Penegakan integritas referensial, `CHECK` constraints, dan `UNIQUE` constraints di level PostgreSQL. |
| **Defense-in-Depth** | **PostgreSQL Row Level Security (RLS)** | Lapisan keamanan tambahan pada level database untuk isolasi `workspace_id`. |

---

## 4. Development Tools, CI/CD & Infrastruktur

### Development Tools
- **pnpm**: Pengelola paket frontend (`apps/web`).
- **Composer**: Pengelola paket backend (`apps/api`).
- **Git & GitHub**: Version control dan kolaborasi repository.
- **Docker & Docker Compose**: Kontainerisasi dan orkestrasi layanan lokal yang konsisten antar environment.
- **VS Code** (atau IDE yang kompatibel).

### CI/CD (GitHub Actions)
Pipeline otomatis yang berjalan pada setiap pull request dan branch utama:
- **Automated Linting**: ESLint/Prettier (atau linter terkonfigurasi) di frontend; Laravel Pint check di backend.
- **Type Checking**: `tsc --noEmit` (TypeScript strict) di frontend; Larastan di backend.
- **Automated Testing**: Pest test suite di backend (dan test frontend bila ditambahkan).
- **Production Build**: Verifikasi build produksi Next.js dan kesiapan artefak Laravel.
- **Dependency Security Scanning**: Audit kerentanan dependensi (`pnpm audit`, `composer audit`, dan/atau GitHub Dependabot/CodeQL).

### Monitoring & Infrastructure
- **Sentry**: Pelacakan error dan performa pada frontend Next.js dan backend Laravel.
- **Redis**: Cache dan queue driver untuk pemrosesan latar belakang jika dibutuhkan.
- **S3-compatible Object Storage**: Penyimpanan objek (misalnya lampiran bukti transaksi) jika dibutuhkan.
- **Automated Database Backup**: Pencadangan PostgreSQL otomatis terjadwal.

---

## 5. Teknologi yang Dilarang

Untuk menjaga keseragaman arsitektur dan menghindari kompleksitas yang tidak diinginkan, teknologi berikut **dilarang** digunakan pada proyek ini:

- **Prisma** (Database dikelola melalui Laravel Migration dan Eloquent ORM).
- **NestJS** (Backend wajib menggunakan Laravel 13).
- **Better Auth** (Autentikasi wajib menggunakan Laravel Sanctum SPA).
- **Inertia.js** (Frontend dan Backend wajib berkomunikasi melalui REST API terpisah).
- **Microservices** (Backend wajib menggunakan pendekatan Modular Monolith).
- **Tipe `FLOAT` / `DOUBLE` / `REAL`** untuk penyimpanan atau perhitungan nominal uang di database maupun business logic.
