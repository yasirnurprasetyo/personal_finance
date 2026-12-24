# ARCHITECTURE — Personal Finance Accounting System

## 1. Gambaran Umum Arsitektur

Aplikasi **Personal Finance Accounting System** menggunakan arsitektur **Frontend dan Backend Terpisah (*Decoupled Client-Server Architecture*)**:

- **Frontend (`apps/web`)**: Aplikasi web SPA/SSR modern berbasis **Next.js App Router** yang berfungsi murni sebagai lapisan presentasi (*presentation layer*) dan interaksi pengguna berbahasa Indonesia.
- **Backend (`apps/api`)**: Aplikasi REST API berbasis **Laravel 13** yang dirancang dengan pola **Modular Monolith** sebagai satu-satunya pusat logika bisnis (*business logic*), mesin akuntansi (*Accounting Engine*), autentikasi, dan otorisasi.
- **Database**: **PostgreSQL** sebagai *Single Source of Truth* untuk seluruh data relasional dan catatan akuntansi yang terikat integritas transaksional ACID.

> **Batasan Arsitektur Tegas**:
> Sistem **tidak menggunakan** arsitektur microservices, **tidak menggunakan** Inertia.js, **tidak menggunakan** NestJS, **tidak menggunakan** Prisma, dan **tidak menggunakan** Better Auth.

```text
+-----------------------------------+          HTTPS / REST JSON (Cookie + CSRF)         +-----------------------------------------+
|        FRONTEND (apps/web)        |  ----------------------------------------------->  |           BACKEND (apps/api)            |
|  Next.js App Router + TypeScript  |                                                    |      Laravel 13 (Modular Monolith)      |
|  Tailwind + shadcn/ui + Recharts  |  <-----------------------------------------------  |  Sanctum | Policies | Accounting Engine |
|  TanStack Query + RHF + Zod       |          JSON Responses & Error Envelopes          +-----------------------------------------+
+-----------------------------------+                                                                        |
                                                                                                             | Eloquent ORM & DB::transaction
                                                                                                             v
                                                                                         +-----------------------------------------+
                                                                                         |          DATABASE (PostgreSQL)          |
                                                                                         |  UUID PK | NUMERIC | FK & Constraints   |
                                                                                         |  Row Level Security (RLS)               |
                                                                                         +-----------------------------------------+
```

---

## 2. Struktur Repository yang Direncanakan

Struktur monorepo terorganisasi untuk memisahkan kode frontend, backend, dokumentasi, infrastruktur, dan CI/CD:

```text
personal-finance/               # Root workspace proyek (/home/yasir/accounting-system)
├── apps/
│   ├── web/                    # Frontend: Next.js App Router (dikelola dengan pnpm)
│   └── api/                    # Backend: Laravel 13 REST API (dikelola dengan Composer)
│
├── docs/                       # Dokumentasi arsitektur, spesifikasi, dan panduan
│   ├── MASTER_SPECIFICATION.md
│   ├── ARCHITECTURE.md
│   ├── TECH_STACK.md
│   └── DEVELOPMENT_GUIDELINES.md
│
├── infrastructure/
│   └── docker/                 # Dockerfile & konfigurasi service (Nginx/PHP-FPM/Node/Postgres)
│
├── .github/
│   └── workflows/              # Pipeline CI/CD GitHub Actions
│
├── docker-compose.yml          # Orkestrasi layanan lokal (web, api, postgres, redis, dll.)
└── README.md                   # Ringkasan onboarding repository
```

---

## 3. Pembagian Tanggung Jawab Frontend dan Backend

Pemisahan tanggung jawab diterapkan secara ketat untuk menjaga integritas akuntansi dan mencegah kebocoran logika bisnis ke sisi klien.

### Tanggung Jawab Frontend (`apps/web`)
- Menyajikan antarmuka pengguna berbahasa Indonesia yang responsif menggunakan Tailwind CSS dan shadcn/ui.
- Mengelola navigasi App Router, state formulir (React Hook Form), dan validasi bentuk masukan awal di klien menggunakan Zod (hanya sebagai UX feedback).
- Mengelola pengambilan data, caching, invalidasi cache, dan sinkronisasi status mutasi melalui TanStack Query.
- Menampilkan visualisasi grafik keuangan (Recharts) berdasarkan data agregasi yang telah dihitung oleh backend.
- Melakukan pemformatan tampilan mata uang IDR (`Rp`) dan konversi tampilan tanggal/waktu ke zona waktu `Asia/Jakarta`.
- **Larangan Mutlak Frontend**:
  - Tidak boleh menjalankan business logic akuntansi.
  - Tidak boleh menentukan pasangan akun debit/kredit sebagai sumber kebenaran.
  - Tidak boleh menghitung saldo akhir akun, laba/rugi, atau neraca secara mandiri sebagai sumber kebenaran.

### Tanggung Jawab Backend (`apps/api`)
- Bertindak sebagai pusat tunggal (*Single Source of Truth*) seluruh business logic dan aturan akuntansi.
- Mengelola autentikasi pengguna (Laravel Sanctum) dan otorisasi akses workspace (Policies & Gates).
- Memvalidasi seluruh input HTTP menggunakan **Laravel Form Request**.
- Mengelola **Accounting Engine**: transformasi transaksi (pemasukan, pengeluaran, transfer, jurnal umum) menjadi jurnal double-entry, validasi debit = kredit, atomic posting, imutabilitas jurnal *posted*, dan *reversal journal*.
- Mengelola validasi *Idempotency-Key*, kunci periode keuangan (*Period Closing*), dan pencatatan *Audit Trail*.
- Menyediakan endpoint REST API untuk laporan keuangan (Buku Besar, Neraca Saldo, Laba Rugi, Neraca) yang seluruh kalkulasinya dieksekusi di sisi server/database.

---

## 4. Arsitektur Modular Monolith pada Backend Laravel

Backend Laravel 13 disusun sebagai **Modular Monolith** agar batas domain akuntansi tetap jelas tanpa kompleksitas jaringan microservices. Setiap modul memiliki tanggung jawab terisolasi dan berkomunikasi melalui antarmuka layanan/kontrak internal di dalam satu proses aplikasi.

### Rancangan Modul Domain Inti

| Modul | Tanggung Jawab Utama |
| :--- | :--- |
| **Identity & Auth** | Manajemen akun pengguna, profil, sesi SPA Sanctum, dan verifikasi kredensial. |
| **Workspace & Access** | Pembuatan workspace, manajemen anggota, peran (*owner/admin/member/viewer* sesuai kebutuhan), dan penegakan isolasi tenant. |
| **Chart of Accounts (CoA)** | Pengelolaan kategori dan akun akuntansi (Aset, Liabilitas, Ekuitas, Pendapatan, Beban) per workspace. |
| **Accounting Engine** | Inti mesin double-entry: pembuatan jurnal, validasi `debit = credit`, atomic posting, penjagaan imutabilitas, dan *reversal journal*. |
| **Transactions** | Pemrosesan alur bisnis untuk Pemasukan, Pengeluaran, Transfer, dan Jurnal Umum yang memanggil Accounting Engine. |
| **Period Closing** | Pengelolaan periode akuntansi per workspace, proses penutupan periode, dan validasi kunci tanggal transaksi. |
| **Reporting** | Query dan agregasi laporan keuangan (Buku Besar, Neraca Saldo, Laba Rugi, Neraca, ringkasan dashboard). |
| **Audit Trail** | Pencatatan *append-only* atas seluruh event penting sistem dan mutasi keuangan. |

---

## 5. Komunikasi Next.js dengan Laravel REST API

1. **Protokol & Format Pertukaran**
   - Komunikasi menggunakan **REST API** berbasis JSON melalui HTTPS (HTTP di lingkungan pengembangan lokal).
   - Prefiks endpoint terversi, misalnya `/api/v1/...`.
   - Seluruh request menyertakan header `Accept: application/json` dan `Content-Type: application/json`.
2. **Scoping Konteks Workspace**
   - Endpoint yang beroperasi pada data keuangan wajib menyertakan konteks workspace secara eksplisit, baik melalui path resource (`/api/v1/workspaces/{workspaceId}/...`) maupun header terverifikasi, dan divalidasi ulang oleh backend terhadap keanggotaan pengguna terautentikasi.
3. **Idempotency pada Mutasi Keuangan**
   - Request pembuatan/posting transaksi dan jurnal dari Next.js mengirimkan header `Idempotency-Key` (berupa UUID v4 per aksi submit).
   - Backend menyimpan hasil response untuk kunci tersebut dalam ruang lingkup user/workspace guna mencegah duplikasi jurnal jika terjadi *double submit* atau *network retry*.
4. **Representasi Nominal & Waktu di Wire Protocol**
   - Nominal IDR dikirim sebagai representasi string desimal tervalidasi (atau angka presisi tetap tanpa floating-point) agar tidak kehilangan presisi saat serialisasi JSON.
   - Timestamp dikirim dalam format ISO-8601 lengkap dengan offset/UTC; tanggal akuntansi (*transaction_date*) dikirim sebagai tanggal kalender `YYYY-MM-DD` sesuai konteks `Asia/Jakarta`.
5. **Penanganan Error Terstandar**
   - Validasi Form Request Laravel mengembalikan HTTP `422 Unprocessable Entity` dengan struktur `message` dan `errors` berbahasa Indonesia agar mudah dipetakan oleh React Hook Form di frontend.
   - Pelanggaran otorisasi mengembalikan `403 Forbidden`; sesi tidak valid mengembalikan `401 Unauthorized`; konflik periode tertutup/idempotency mengembalikan `409 Conflict` atau `422` sesuai konvensi API.

---

## 6. Pendekatan Autentikasi Laravel Sanctum untuk SPA

Karena frontend (Next.js) dan backend (Laravel) dipisahkan namun melayani aplikasi SPA yang sama, autentikasi menggunakan **Laravel Sanctum SPA Authentication (Stateful Cookie-Based)**:

1. **Konfigurasi Domain, CORS & Cookie**
   - Frontend dan backend beroperasi pada domain yang berbagi *top-level site* (secara lokal `http://localhost:3000` dan `http://localhost:8000`) dengan `SANCTUM_STATEFUL_DOMAINS=localhost:3000,127.0.0.1:3000`, `SESSION_DOMAIN=localhost`, `SESSION_HTTP_ONLY=true`, dan `SESSION_SAME_SITE=lax` (`SESSION_SECURE_COOKIE=true` di HTTPS/produksi).
   - `Access-Control-Allow-Credentials: true` diaktifkan pada `config/cors.php` untuk `CORS_ALLOWED_ORIGINS`, dan client terpusat di Next.js (`apps/web/lib/api-client.ts`) selalu menyertakan `credentials: 'include'`.
2. **Endpoint Autentikasi API (`apps/api/routes/api.php`)**
   - `GET /sanctum/csrf-cookie` — Inisialisasi cookie `XSRF-TOKEN`.
   - `POST /api/register` — Registrasi akun baru (`User` ber-UUID, validasi `RegisterRequest`, transaksi database, langsung membentuk sesi login).
   - `POST /api/login` — Autentikasi email/password dengan proteksi *rate limiting* (`throttle:login`, maks 5 percobaan/menit per email+IP).
   - `POST /api/logout` — Dilindungi `auth:sanctum`; mencabut autentikasi, menginvalidasi sesi, dan meregenerasi CSRF token.
   - `GET /api/user` — Dilindungi `auth:sanctum`; mengembalikan data pengguna terautentikasi melalui `UserResource` (tanpa field sensitif `password` atau `remember_token`).
3. **Alur Sesi Frontend (`apps/web`)**
   - `AuthProvider` memeriksa status autentikasi saat aplikasi dimuat melalui `GET /api/user`.
   - Rute terproteksi (`(app)`) dibungkus `AuthGuard` yang mengalihkan pengguna belum login ke `/login`.
   - Rute tamu (`/login`, `/register`) mengalihkan pengguna yang sudah login ke `/dashboard`.
   - Tidak ada *bearer token* atau kredensial jangka panjang yang disimpan di `localStorage` atau `sessionStorage` browser.

---

## 7. Arsitektur Workspace, Keamanan Multi-User & Workspace Isolation

Setiap ruang kerja keuangan (*workspace*) bertipe `PERSONAL`, `FAMILY`, atau `SHARED` menjadi batas isolasi penuh bagi seluruh data akuntansi (`workspaces` dan `workspace_members`). Pembuat workspace otomatis didaftarkan sebagai `owner_id` sekaligus anggota pertama dalam satu `DB::transaction`.

### Endpoint Workspace API (`apps/api/routes/api.php`)
Seluruh endpoint dilindungi middleware `auth:sanctum`:
- `GET /api/workspaces` — Daftar workspace yang diikuti pengguna (`Workspace::forMember($user)`).
- `POST /api/workspaces` — Pembuatan workspace baru (`StoreWorkspaceRequest`) + keanggotaan pemilik atomik.
- `GET /api/workspaces/current` — Resolusi dan validasi workspace aktif (`CurrentWorkspaceResolver`).
- `GET /api/workspaces/{workspace}` — Detail workspace (otorisasi `WorkspacePolicy@view`, seluruh anggota).
- `PATCH /api/workspaces/{workspace}` — Pembaruan workspace (`UpdateWorkspaceRequest`, peran `OWNER` atau `ADMIN` via `WorkspacePolicy@update`).
- `DELETE /api/workspaces/{workspace}` — Penghapusan workspace (hanya `OWNER` via `WorkspacePolicy@delete`).
- `GET /api/workspaces/{workspace}/members` — Daftar anggota workspace (otorisasi `WorkspacePolicy@viewMembers`, peran `OWNER` & `ADMIN`).
- `PATCH /api/workspaces/{workspace}/members/{member}` — Perubahan peran anggota (`UpdateWorkspaceMemberRoleRequest`, otorisasi `WorkspaceMemberPolicy@updateRole`).
- `DELETE /api/workspaces/{workspace}/members/{member}` — Penghapusan anggota (`WorkspaceMemberPolicy@remove`).
- `POST /api/workspaces/{workspace}/transfer-ownership` — Transfer kepemilikan atomik (`TransferOwnershipRequest`, hanya `OWNER` via `WorkspacePolicy@transferOwnership`).

### Perilaku Pemilihan & Pergantian Workspace Aktif
- **Validasi Server-Side (`CurrentWorkspaceResolver`)**: Workspace aktif diselesaikan dari header `X-Workspace-Id` (atau query `workspace_id`) bila dikirim, lalu diverifikasi keanggotaannya di database; akses dengan UUID workspace non-anggota ditolak dengan `403 Forbidden`. Jika tidak ada header, backend membaca `current_workspace_id` dari sesi Sanctum atau melakukan fallback ke workspace pertama milik pengguna.
- **Konteks Frontend (`WorkspaceProvider`)**: Menyimpan state `workspaces`, `currentWorkspace`, dan `workspaceVersion`. Hint ID workspace disimpan per-user di `localStorage` semata untuk konsistensi saat *refresh* dan selalu divalidasi ulang oleh backend. Saat pengguna berpindah workspace, header `X-Workspace-Id` diperbarui pada `api-client`, `workspaceVersion` dinaikkan untuk memicu ulang render/fetch modul terikat workspace, dan `router.refresh()` dijalankan.
- **Fondasi Middleware Bisnis (`EnsureWorkspaceContext`)**: Tersedia untuk endpoint modul keuangan pada phase selanjutnya agar setiap request bisnis wajib memiliki konteks workspace terverifikasi.

### Otorisasi Berbasis Peran (RBAC) per Workspace
Peran pengguna melekat pada keanggotaan workspace (`workspace_members.role`, bukan langsung pada akun `users`) dan dikelola secara terpusat melalui enum `App\Enums\WorkspaceRole`, `App\Policies\WorkspacePolicy`, `App\Policies\WorkspaceMemberPolicy`, serta `App\Services\WorkspaceMembershipService`:

1. **Definisi Peran (`WorkspaceRole`)**:
   - **OWNER**: Kontrol penuh atas workspace (lihat/ubah/hapus workspace, kelola seluruh anggota non-owner, ubah role `ADMIN`/`MEMBER`/`VIEWER`, transfer kepemilikan, akses seluruh fitur). Setiap workspace dijamin hanya memiliki tepat satu `OWNER` aktif (diperkuat dengan *partial unique index* `workspace_members_single_owner_unique`).
   - **ADMIN**: Dapat melihat dan mengubah pengaturan workspace yang diizinkan, melihat daftar anggota, serta mengelola dan menghapus anggota ber-peran `MEMBER` dan `VIEWER`. Tidak boleh menghapus workspace, mentransfer kepemilikan, menetapkan peran `OWNER`/`ADMIN`, atau mengelola `OWNER` maupun sesama `ADMIN`.
   - **MEMBER**: Akses operasional modul keuangan (fondasi `manageFinancialRecords`/`readFinancialRecords`), namun dilarang melihat/mengelola anggota, mengubah peran, maupun mengubah pengaturan/kepemilikan workspace.
   - **VIEWER**: Akses baca-saja (*read-only*) terhadap informasi workspace dan catatan keuangan (`readFinancialRecords`), tanpa izin mutasi data keuangan, keanggotaan, maupun pengaturan workspace.

2. **Aturan Keamanan & Anti-Eskalasi**:
   - Tidak ada anggota yang dapat menaikkan atau menurunkan perannya sendiri via endpoint ubah role; perubahan `OWNER` hanya boleh dilakukan melalui mekanisme transfer kepemilikan.
   - `OWNER` terakhir tidak dapat dihapus atau keluar dari workspace sebelum kepemilikan ditransfer ke anggota lain.
   - Akses lintas workspace ditolak dengan `403 Forbidden`, sedangkan referensi UUID anggota dari workspace lain pada URL workspace yang valid ditolak dengan `404 Not Found`.

3. **Perilaku Transfer Kepemilikan (`POST /api/workspaces/{workspace}/transfer-ownership`)**:
   - Hanya `OWNER` aktif yang dapat menginisiasi transfer.
   - Pengguna tujuan harus sudah berstatus anggota aktif pada workspace yang sama (ditolak `422` jika bukan anggota atau jika menunjuk diri sendiri).
   - Berjalan secara atomik di dalam `DB::transaction` dengan `lockForUpdate()`: peran `OWNER` lama diturunkan menjadi `ADMIN` terlebih dahulu, peran anggota tujuan dinaikkan menjadi `OWNER`, `workspaces.owner_id` diperbarui, jumlah `OWNER` diverifikasi tepat `1`, dan aktivitas dicatat pada log audit terstruktur (`workspace.ownership_transferred`).

### Prinsip Isolasi Data Berlapis
1. **Identitas Resource Berbasis UUID**
   - Seluruh tabel utama (`users`, `workspaces`, `workspace_members`, dan tabel akuntansi mendatang) menggunakan `UUID` sebagai primary key untuk mencegah enumerasi ID berurutan (*IDOR*).
2. **Otorisasi Berlapis (Middleware + Policies + Gates)**
   - Setiap request terautentikasi harus melewati pemeriksaan keanggotaan workspace (`EnsureWorkspaceContext` / `Workspace::forMember`).
   - **Laravel Policies & Gates** (`WorkspacePolicy` dan `WorkspaceMemberPolicy`) memverifikasi izin aksi pada workspace dan anggota berdasarkan peran aktif pengguna pada workspace terkait.
3. **Strict Workspace Scoping di Eloquent**
   - Setiap query pada data keuangan wajib memfilter `workspace_id` secara eksplisit melalui scope/repository yang terikat ke workspace aktif.
   - Validasi Form Request dan Accounting Engine wajib memastikan seluruh akun (`account_id`) yang direferensikan dalam satu transaksi/jurnal berasal dari `workspace_id` yang sama.
4. **PostgreSQL Row Level Security (RLS)**
   - PostgreSQL RLS disiapkan sebagai lapisan keamanan pertahanan mendalam (*defense-in-depth*) pada tabel-tabel sensitif berkolom `workspace_id`.
   - Koneksi/transaksi database pada request terautentikasi dapat menetapkan variabel sesi PostgreSQL (misalnya `SET LOCAL app.current_workspace_id = '...'`), sehingga kebijakan RLS pada level database tetap memblokir pembacaan atau penulisan lintas workspace meskipun terjadi kelalaian di lapisan aplikasi.

---

## 8. Standar Database untuk Aplikasi Akuntansi

PostgreSQL dipilih sebagai basis data utama dengan standar ketat untuk sistem pembukuan double-entry:

1. **Primary Key & Relasi**
   - Seluruh entitas menggunakan `UUID` sebagai primary key.
   - Foreign key constraint ditegakkan di level database (`ON DELETE RESTRICT` untuk entitas akuntansi historis seperti akun CoA yang sudah memiliki jurnal, guna menjaga integritas buku besar).
2. **Tipe Data Nominal Keuangan**
   - Seluruh kolom jumlah uang (debit, kredit, nominal transaksi, saldo) wajib menggunakan `NUMERIC` PostgreSQL (contoh: `NUMERIC(18, 2)` atau `NUMERIC(19, 4)`), **dilarang keras** menggunakan `FLOAT`, `DOUBLE PRECISION`, atau `REAL`.
   - Constraint `CHECK` di database diterapkan untuk mencegah nilai negatif pada kolom debit/kredit (`debit >= 0`, `credit >= 0`) dan memastikan setiap baris jurnal hanya mengisi salah satu sisi atau bernilai valid sesuai aturan desain skema.
3. **Integritas Transaksional & Concurrency**
   - Posting jurnal selalu dijalankan dalam `DB::transaction` PostgreSQL.
   - Untuk operasi sensitif terhadap *race condition* (misalnya validasi period closing, idempotency check, atau pembaruan urutan nomor jurnal), gunakan penguncian pesimistik (`SELECT ... FOR UPDATE`) atau *unique constraint* di database.
4. **Imutabilitas & Auditability**
   - Jurnal berstatus *posted* dilindungi dari modifikasi di level service/model dan dapat diperkuat dengan trigger/rule proteksi di PostgreSQL pada fase implementasi jika diperlukan.
   - Seluruh tabel inti mencatat kolom audit waktu (`created_at`, `updated_at`) dengan `TIMESTAMPTZ` (dan pencatat aktor seperti `created_by` pada dokumen transaksi/jurnal/audit log).
5. **Zona Waktu**
   - Database beroperasi dengan penyimpanan timestamp berzona waktu (`TIMESTAMPTZ` berbasis UTC), sementara tanggal pembukuan (*entry_date* / *transaction_date*) bertipe `DATE` mengikuti kalender bisnis `Asia/Jakarta`.

---

## 9. Infrastruktur Pendukung & Observabilitas

- **Error Monitoring**: **Sentry** dipasang baik pada Next.js maupun Laravel untuk melacak exception, performa API, dan konteks request (dengan penyaringan ketat agar data sensitif/PII tidak bocor).
- **Cache & Queue**: **Redis** digunakan bila dibutuhkan untuk session store, cache laporan/konfigurasi, rate limiting, serta antrean job asinkron (misalnya ekspor laporan atau notifikasi).
- **Object Storage**: **S3-compatible storage** digunakan bila dibutuhkan untuk penyimpanan bukti transaksi/lampiran secara terpisah dari filesystem kontainer aplikasi.
- **Database Backup**: Mekanisme *automated database backup* PostgreSQL secara terjadwal dengan retensi terkelola dan verifikasi pemulihan.

---

## 10. Fondasi Master Data: Chart of Accounts & Categories (Phase 5A)

### 1. Struktur Chart of Accounts (`accounts`)
Setiap workspace memiliki bagan akun terisolasi (`accounts`) tanpa daftar CoA baku yang dipaksakan (*non-hardcoded*), dengan struktur kolom:
- `id` (`UUID`, primary key)
- `workspace_id` (`UUID`, foreign key ke `workspaces.id`, `ON DELETE CASCADE`)
- `code` (`VARCHAR(50)`, wajib, unik per workspace via `UNIQUE (workspace_id, code)`)
- `name` (`VARCHAR(150)`, wajib)
- `account_type` (`VARCHAR(20)`, wajib: `ASSET`, `LIABILITY`, `EQUITY`, `INCOME`, `EXPENSE`)
- `normal_balance` (`VARCHAR(10)`, wajib: `DEBIT`, `CREDIT`)
- `parent_id` (`UUID`, nullable, self-referential foreign key ke `accounts.id`, `ON DELETE RESTRICT`)
- `description` (`TEXT`, nullable)
- `is_active` (`BOOLEAN`, default `true`)
- `is_system` (`BOOLEAN`, default `false`, terlindungi dari penghapusan dan tidak dapat dimodifikasi oleh client)
- `created_at`, `updated_at`

#### Pemetaan Tipe Akun & Saldo Normal
| `account_type` | Label | `normal_balance` Wajib |
| :--- | :--- | :--- |
| `ASSET` | Aset | `DEBIT` |
| `EXPENSE` | Beban | `DEBIT` |
| `LIABILITY` | Liabilitas | `CREDIT` |
| `EQUITY` | Ekuitas | `CREDIT` |
| `INCOME` | Pendapatan | `CREDIT` |

Backend (`AccountService` dan `CHECK` constraint PostgreSQL) memvalidasi bahwa pasangan `account_type` dan `normal_balance` selalu konsisten baik saat pembuatan maupun pembaruan.

### 2. Struktur Categories (`categories`)
Kategori (`categories`) merupakan data klasifikasi transaksi (bukan entri jurnal) yang terikat pada workspace:
- `id` (`UUID`, primary key)
- `workspace_id` (`UUID`, foreign key ke `workspaces.id`, `ON DELETE CASCADE`)
- `name` (`VARCHAR(120)`, wajib, unik per `(workspace_id, type)`)
- `type` (`VARCHAR(20)`, wajib: `INCOME`, `EXPENSE`)
- `parent_id` (`UUID`, nullable, self-referential foreign key ke `categories.id`, `ON DELETE RESTRICT`)
- `linked_coa_id` (`UUID`, nullable, foreign key ke `accounts.id`, `ON DELETE RESTRICT`)
- `description` (`TEXT`, nullable)
- `is_active` (`BOOLEAN`, default `true`)
- `created_at`, `updated_at`

#### Kompatibilitas Kategori ke CoA
- Kategori bertipe `INCOME` hanya dapat ditautkan (`linked_coa_id`) ke akun CoA dalam workspace yang sama dengan `account_type = INCOME`.
- Kategori bertipe `EXPENSE` hanya dapat ditautkan (`linked_coa_id`) ke akun CoA dalam workspace yang sama dengan `account_type = EXPENSE`.
- Kategori induk (`parent_id`) harus berasal dari workspace yang sama dan memiliki `type` yang sama.

### 3. Endpoint API Master Data (`apps/api/routes/api.php`)
Seluruh endpoint dilindungi `auth:sanctum` dan scoped terhadap `{workspace}`:

#### Chart of Accounts (`/api/workspaces/{workspace}/accounts`)
- `GET /api/workspaces/{workspace}/accounts` — Daftar CoA (mendukung `search` kode/nama, `account_type`, `is_active`, `parent_id`, `root_only`, `tree`, `per_page`, `page`).
- `POST /api/workspaces/{workspace}/accounts` — Buat akun baru.
- `GET /api/workspaces/{workspace}/accounts/{account}` — Detail akun beserta relasi `parent` dan `children`.
- `PUT /api/workspaces/{workspace}/accounts/{account}` — Perbarui akun.
- `DELETE /api/workspaces/{workspace}/accounts/{account}` — Hapus akun.

#### Categories (`/api/workspaces/{workspace}/categories`)
- `GET /api/workspaces/{workspace}/categories` — Daftar kategori (mendukung `search` nama, `type`, `is_active`, `parent_id`, `root_only`, `tree`, `per_page`, `page`).
- `POST /api/workspaces/{workspace}/categories` — Buat kategori baru.
- `GET /api/workspaces/{workspace}/categories/{category}` — Detail kategori beserta relasi `parent`, `linked_coa`, dan `children`.
- `PUT /api/workspaces/{workspace}/categories/{category}` — Perbarui kategori.
- `DELETE /api/workspaces/{workspace}/categories/{category}` — Hapus kategori.

### 4. Aturan Validasi & Otorisasi
- **Otorisasi RBAC (`AccountPolicy`, `CategoryPolicy`, `WorkspacePolicy`, `WorkspaceRole`)**:
  - `OWNER` dan `ADMIN` memiliki izin penuh mengelola master data (`canManageMasterData`).
  - `MEMBER` dan `VIEWER` hanya memiliki izin baca (`canReadMasterData`); permintaan `POST`, `PUT`, dan `DELETE` ditolak dengan `403 Forbidden`.
  - Non-anggota workspace ditolak dengan `403 Forbidden`; referensi UUID akun/kategori dari workspace lain pada URL workspace yang valid ditolak dengan `404 Not Found`.
- **Validasi Integritas & Hierarki (`422 Unprocessable Entity`)**:
  - Penolakan duplikasi `code` akun per workspace (case-insensitive) dan duplikasi `name` kategori per `(workspace_id, type)` (case-insensitive).
  - Penolakan `account_type`, `normal_balance`, atau `type` kategori di luar enum serta ketidakcocokan `account_type` ↔ `normal_balance`.
  - Penolakan `parent_id` yang menunjuk diri sendiri, berasal dari workspace berbeda, berbeda tipe (khusus kategori), atau menimbulkan siklus (*circular hierarchy*).
  - Penolakan penghapusan akun sistem (`is_system = true`), akun yang masih memiliki sub-akun atau ditautkan ke kategori, serta kategori yang masih memiliki sub-kategori.

---

## 11. Master Data Operasional: Cash & Bank, Related Parties & Payment Methods (Phase 5B)

### 1. Model Data Cash & Bank (`cash_bank_accounts`)
Menyimpan akun kas, rekening bank, dan dompet digital milik workspace yang terhubung 1-to-1 ke akun COA bertipe `ASSET`:
- `id` (`UUID`, primary key)
- `workspace_id` (`UUID`, foreign key ke `workspaces.id`, `ON DELETE CASCADE`)
- `linked_coa_id` (`UUID`, wajib, `UNIQUE`, foreign key ke `accounts.id`, `ON DELETE RESTRICT`)
- `name` (`VARCHAR(150)`, wajib)
- `account_type` (`VARCHAR(20)`, wajib: `CASH`, `BANK`, `E_WALLET`)
- `institution_name` (`VARCHAR(150)`, nullable)
- `account_number` (`VARCHAR(100)`, nullable — selalu di-masking pada respons API melalui `CashBankAccount::maskedAccountNumber()`)
- `description` (`TEXT`, nullable)
- `is_active` (`BOOLEAN`, default `true`)
- `created_at`, `updated_at`

Aturan akuntansi:
- Tidak menyimpan kolom saldo (`balance` / `current_balance`) yang dapat diedit manual; saldo akun kas & bank dihitung dari jurnal *posted* pada phase transaksi/pelaporan.
- Akun COA tertaut harus berasal dari workspace yang sama, bertipe `ASSET`, dan tidak boleh dipakai bersama oleh lebih dari satu record Cash & Bank.

### 2. Model Data Related Parties (`related_parties`)
Menyimpan pihak terkait transaksi (pelanggan, pemasok, karyawan, lainnya) secara opsional untuk transaksi mendatang:
- `id` (`UUID`, primary key)
- `workspace_id` (`UUID`, foreign key ke `workspaces.id`, `ON DELETE CASCADE`)
- `name` (`VARCHAR(150)`, wajib)
- `party_type` (`VARCHAR(20)`, wajib: `CUSTOMER`, `SUPPLIER`, `EMPLOYEE`, `OTHER`)
- `email` (`VARCHAR(150)`, nullable, tervalidasi format email bila diisi)
- `phone` (`VARCHAR(50)`, nullable)
- `address` (`TEXT`, nullable)
- `notes` (`TEXT`, nullable)
- `is_active` (`BOOLEAN`, default `true`)
- `created_at`, `updated_at`

### 3. Model Data Payment Methods (`payment_methods`)
Menyimpan klasifikasi metode pembayaran per workspace (bukan akun keuangan dan tidak menyimpan kredensial sensitif):
- `id` (`UUID`, primary key)
- `workspace_id` (`UUID`, foreign key ke `workspaces.id`, `ON DELETE CASCADE`)
- `name` (`VARCHAR(120)`, wajib, unik per `(workspace_id, method_type)`)
- `method_type` (`VARCHAR(20)`, wajib: `CASH`, `BANK_TRANSFER`, `DEBIT_CARD`, `CREDIT_CARD`, `E_WALLET`, `OTHER`)
- `description` (`TEXT`, nullable)
- `is_active` (`BOOLEAN`, default `true`)
- `created_at`, `updated_at`

Keamanan kredensial:
- Request dengan field kredensial sensitif (`card_number`, `pin`, `cvv`, `password`) ditolak dengan `422 Unprocessable Entity` dan tidak pernah disimpan di database.

### 4. Endpoint API (`apps/api/routes/api.php`)
Seluruh endpoint dilindungi `auth:sanctum` dan scoped terhadap `{workspace}` dengan paginasi (`per_page`, `page`):
- **Cash & Bank (`/api/workspaces/{workspace}/cash-bank`)**:
  - `GET /api/workspaces/{workspace}/cash-bank` — Daftar akun (`search` nama/institusi, `account_type`, `is_active`)
  - `POST /api/workspaces/{workspace}/cash-bank` — Buat akun Kas & Bank
  - `GET /api/workspaces/{workspace}/cash-bank/{account}` — Detail akun (nomor rekening di-masking)
  - `PUT /api/workspaces/{workspace}/cash-bank/{account}` — Perbarui akun
  - `DELETE /api/workspaces/{workspace}/cash-bank/{account}` — Hapus akun (tidak menghapus COA tertaut)
- **Related Parties (`/api/workspaces/{workspace}/parties`)**:
  - `GET /api/workspaces/{workspace}/parties` — Daftar pihak terkait (`search` nama, `party_type`, `is_active`)
  - `POST /api/workspaces/{workspace}/parties` — Buat pihak terkait
  - `GET /api/workspaces/{workspace}/parties/{party}` — Detail pihak terkait
  - `PUT /api/workspaces/{workspace}/parties/{party}` — Perbarui pihak terkait
  - `DELETE /api/workspaces/{workspace}/parties/{party}` — Hapus pihak terkait
- **Payment Methods (`/api/workspaces/{workspace}/payment-methods`)**:
  - `GET /api/workspaces/{workspace}/payment-methods` — Daftar metode pembayaran (`search` nama, `method_type`, `is_active`)
  - `POST /api/workspaces/{workspace}/payment-methods` — Buat metode pembayaran
  - `GET /api/workspaces/{workspace}/payment-methods/{method}` — Detail metode pembayaran
  - `PUT /api/workspaces/{workspace}/payment-methods/{method}` — Perbarui metode pembayaran
  - `DELETE /api/workspaces/{workspace}/payment-methods/{method}` — Hapus metode pembayaran

### 5. Otorisasi & Aturan Penghapusan Aman
- **Otorisasi RBAC**: Menggunakan trait bersama `AuthorizesWorkspaceMasterData` pada `CashBankAccountPolicy`, `RelatedPartyPolicy`, dan `PaymentMethodPolicy` yang mendelegasikan izin ke `WorkspaceRole::canManageMasterData()` (`OWNER`, `ADMIN`) dan `WorkspaceRole::canReadMasterData()` (`MEMBER`, `VIEWER`). Akses lintas workspace ditolak (`403` / `404`).
- **Aturan Penghapusan & Integrasi Transaksi Mendatang**:
  - Penghapusan selalu dijalankan dalam `DB::transaction` dengan `lockForUpdate()`, tanpa `CASCADE` terhadap data akuntansi (`Account` menggunakan `ON DELETE RESTRICT`).
  - `MasterDataUsageChecker` menyediakan titik pemeriksaan terpusat sebelum penghapusan; bila record telah direferensikan oleh transaksi keuangan pada phase mendatang, penghapusan ditolak (`422`) dengan rekomendasi menonaktifkan status (`is_active = false`).
  - Saat modul transaksi dibangun, masing-masing model (`CashBankAccount`, `RelatedParty`, `PaymentMethod`) akan menambahkan relasi `transactions(): HasMany` serta foreign key `ON DELETE RESTRICT` pada tabel transaksi.

---

## 12. Antarmuka Frontend Master Data (`apps/web`, Phase 5C)

### 1. Navigasi Master Data (`apps/web/lib/navigation.ts`)
Menu **Master Data** pada sidebar (`SidebarNav`) terhubung ke lima submenu khusus:
- **Daftar Akun (COA)** → `/master-data/accounts`
- **Kategori** → `/master-data/categories`
- **Kas & Bank** → `/master-data/cash-bank`
- **Pihak Terkait** → `/master-data/parties`
- **Metode Pembayaran** → `/master-data/payment-methods`

Halaman indeks `/master-data` menyajikan ringkasan dan tautan langsung ke kelima modul di atas.

### 2. Struktur Halaman & Komponen Master Data
Seluruh halaman berada di dalam grup terproteksi `app/(app)/master-data/*` menggunakan `MasterDataPageShell` dan komponen reusable di `components/master-data/`:
- `MasterDataPageShell` — Menyajikan header halaman, breadcrumb, status workspace aktif, serta indikator peran/mode baca-saja.
- `MasterDataTable` (membungkus `DataTableShell` Phase 2) — Menyajikan toolbar pencarian, filter, skeleton loading, state error beserta tombol coba lagi, empty state, dan paginasi berbahasa Indonesia.
- `MasterDataFilters`, `MasterDataFormDialog`, `StatusBadge`, dan `ConfirmDeleteDialog`.
- **Daftar Akun (`/master-data/accounts`)**: Mendukung tampilan tabel berpaginasi maupun tampilan pohon hierarki (`?tree=true`), pengisian otomatis `normal_balance` berdasarkan `account_type`, pencegahan pemilihan diri sendiri/turunan sebagai `parent_id`, status `Akun Sistem` baca-saja, serta aksi aktivasi/nonaktivasi.
- **Kategori (`/master-data/categories`)**: Mendukung tampilan daftar dan hierarki, penyaringan `parent_id` bertipe sama dan `linked_coa_id` kompatibel (`INCOME` ↔ `INCOME`, `EXPENSE` ↔ `EXPENSE`), serta reset otomatis pilihan tidak kompatibel saat jenis kategori diubah.
- **Kas & Bank (`/master-data/cash-bank`)**: Hanya mengizinkan tautan ke akun COA bertipe `ASSET`, menampilkan nomor rekening tersamar dari API tanpa pernah mengisi ulang input dengan nilai masking, serta menampilkan pemberitahuan bahwa saldo diturunkan dari jurnal akuntansi pada phase mendatang (tanpa input saldo manual).
- **Pihak Terkait (`/master-data/parties`)**: CRUD dan detail untuk tipe `CUSTOMER`, `SUPPLIER`, `EMPLOYEE`, dan `OTHER` dengan validasi email opsional.
- **Metode Pembayaran (`/master-data/payment-methods`)**: CRUD dan detail untuk tipe `CASH`, `BANK_TRANSFER`, `DEBIT_CARD`, `CREDIT_CARD`, `E_WALLET`, dan `OTHER`, dengan pengingat keamanan agar tidak menyimpan nomor kartu, PIN, CVV, maupun kata sandi pembayaran.

### 3. Integrasi API & Isolasi Workspace di Frontend
- Seluruh pemanggilan API terpusat di `apps/web/lib/api-client.ts` dengan tipe request/response pada `apps/web/types/master-data.ts` dan pemetaan label di `apps/web/lib/master-data.ts`.
- Hook `useWorkspaceQuery` (`apps/web/hooks/use-workspace-resource.ts`) mengosongkan data seketika setiap kali `currentWorkspace?.id` atau `workspaceVersion` berubah, membatalkan request sebelumnya dengan `AbortController`, menyegarkan status auth saat respons `401`, dan menampilkan pesan error berbahasa Indonesia saat gagal/ditolak (`403` / `422`).
- Setelah operasi create, update, atau delete berhasil, hook memicu `refetch()` dan menampilkan notifikasi toast (`sonner`).

### 4. Perilaku UI Berbasis Peran (RBAC)
- Fungsi `canActorManageMasterData(role)` pada `apps/web/lib/roles.ts` mengizinkan aksi **Tambah**, **Ubah**, **Aktifkan/Nonaktifkan**, dan **Hapus** hanya untuk `OWNER` dan `ADMIN`.
- Untuk `MEMBER` dan `VIEWER`, kontrol mutasi disembunyikan dan indikator **Mode Baca-Saja** ditampilkan; hanya aksi **Lihat Detail** dan pencarian/filter yang tersedia, sementara backend Laravel tetap menjadi otoritas otorisasi final.

---

## 13. Fondasi Jurnal Double-Entry (`journal_entries` & `journal_entry_lines`, Phase 6A)

### 1. Model Data Header Jurnal (`journal_entries`)
Menyimpan dokumen header jurnal per workspace dengan presisi desimal `NUMERIC(20, 2)`:
- `id` (`UUID`, primary key)
- `workspace_id` (`UUID`, foreign key ke `workspaces.id`, `ON DELETE CASCADE`)
- `journal_number` (`VARCHAR(50)`, nullable hingga proses posting; unique partial index `(workspace_id, journal_number) WHERE journal_number IS NOT NULL`)
- `journal_date` (`DATE`)
- `description` (`TEXT`, wajib)
- `reference_number` (`VARCHAR(100)`, nullable)
- `status` (`VARCHAR(20)`, default `DRAFT`, constraint `CHECK (status IN ('DRAFT', 'POSTED'))`)
- `total_debit` (`NUMERIC(20, 2)`, default `0.00`, `CHECK (total_debit >= 0)`)
- `total_credit` (`NUMERIC(20, 2)`, default `0.00`, `CHECK (total_credit >= 0)`)
- `created_by` (`UUID`, foreign key ke `users.id`, `ON DELETE RESTRICT`)
- `posted_by` (`UUID`, nullable, foreign key ke `users.id`, `ON DELETE RESTRICT`)
- `posted_at` (`TIMESTAMPTZ`, nullable)
- `created_at`, `updated_at`

### 2. Model Data Baris Jurnal (`journal_entry_lines`)
Menyimpan rincian baris debit/kredit jurnal dengan urutan baris terjaga:
- `id` (`UUID`, primary key)
- `journal_entry_id` (`UUID`, foreign key ke `journal_entries.id`, `ON DELETE CASCADE`)
- `account_id` (`UUID`, foreign key ke `accounts.id`, `ON DELETE RESTRICT`)
- `description` (`TEXT`, nullable)
- `debit` (`NUMERIC(20, 2)`, default `0.00`, `CHECK (debit >= 0)`)
- `credit` (`NUMERIC(20, 2)`, default `0.00`, `CHECK (credit >= 0)`)
- `line_number` (`INTEGER`, wajib, `>= 1`, unik per `journal_entry_id`)
- `created_at`, `updated_at`

Aturan integritas baris (divalidasi di `JournalEntryService` menggunakan `DecimalAmount` berbasis `bcmath` dan diperkuat `CHECK` constraint PostgreSQL):
- Setiap baris wajib memiliki tepat satu sisi bernilai positif (`(debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0)`).
- Setiap `account_id` wajib ada di workspace yang sama dengan jurnal dan berstatus aktif (`is_active = true`).
- Akun COA yang sudah direferensikan pada `journal_entry_lines` dilindungi dari penghapusan (`ON DELETE RESTRICT` + penjagaan `AccountService::delete()`).

### 3. Endpoint API Draft Jurnal (`apps/api/routes/api.php`)
Seluruh endpoint dilindungi `auth:sanctum` dan scoped terhadap `{workspace}`:
- `GET /api/workspaces/{workspace}/journals` — Daftar jurnal (mendukung `search` deskripsi/nomor referensi, `status`, `date_from`, `date_to`, `sort_by` `journal_date`/`created_at`, `sort_direction` `asc`/`desc`, `per_page`, `page`).
- `POST /api/workspaces/{workspace}/journals` — Buat draft jurnal baru (minimal 2 baris; `total_debit` dan `total_credit` dihitung otomatis di backend; field lifecycle seperti `status`, `journal_number`, `posted_by`, `posted_at` ditolak bila dikirim client).
- `GET /api/workspaces/{workspace}/journals/{journal}` — Detail jurnal beserta `lines` (berurutan berdasarkan `line_number`), `creator`, dan `poster`.
- `PUT /api/workspaces/{workspace}/journals/{journal}` — Perbarui draft jurnal beserta penggantian baris secara atomik di dalam `DB::transaction` dengan `lockForUpdate()`.
- `DELETE /api/workspaces/{workspace}/journals/{journal}` — Hapus draft jurnal.

### 4. Siklus Hidup Awal (Lifecycle Foundation) & Otorisasi
- **Lifecycle Phase 6A**: Setiap jurnal yang dibuat melalui endpoint Draft API berstatus `DRAFT` dengan `journal_number = null`. Draft boleh sementara belum seimbang (*unbalanced*), dan ditandai via atribut respons `is_balanced`. Jurnal berstatus `POSTED` tidak dapat diubah atau dihapus (`422 Unprocessable Entity`). Mekanisme posting, penomoran final, dan reversal disiapkan untuk Phase 6B.
- **Otorisasi RBAC (`JournalEntryPolicy`, `WorkspaceRole`)**:
  - `OWNER`, `ADMIN`, dan `MEMBER` berhak melihat, membuat, mengubah, dan menghapus draft jurnal (`canManageFinancialRecords`).
  - `VIEWER` hanya memiliki izin baca (`canReadFinancialRecords`).
  - Non-anggota ditolak (`403 Forbidden`), dan akses ID jurnal milik workspace lain pada URL workspace aktif ditolak (`404 Not Found`).

---

## 14. Accounting Posting Engine (Phase 6B)

### 1. Arsitektur Layanan Posting (`JournalPostingService`)
Logika posting jurnal dipisahkan dari controller ke dalam layanan domain terkomposisi:
- `JournalPostingService` — Mengorkestrasi eksekusi idempoten, penguncian baris jurnal (`lockForUpdate()`), pemeriksaan status `DRAFT`, validasi tanggal periode, validasi akuntansi, penomoran, pembaruan status ke `POSTED`, pencatatan `posted_by` dan `posted_at`, serta logging audit.
- `JournalValidationService` — Layanan validasi reusable yang dipakai bersama oleh alur draft (`validateRawLines()`) dan alur posting (`validateForPosting()`): memastikan minimal 2 baris, seluruh akun eksis/aktif/milik workspace yang sama, setiap baris valid (non-negatif, tepat satu sisi `> 0`), `total_debit > 0`, serta `total_debit === total_credit` secara eksak menggunakan `DecimalAmount` (`bcmath`, tanpa `float`).
- `JournalNumberGenerator` — Menghasilkan nomor jurnal berurutan `JRN-YYYY-000001`.
- `IdempotencyService` — Mengelola deduplikasi request mutasi menggunakan tabel `idempotency_keys`.
- `AccountingPeriodGuard` — Kontrak integrasi validasi tanggal periode akuntansi (diimplementasikan sementara oleh `AllowAllPeriodGuard`).

### 2. Siklus Hidup Jurnal & Imutabilitas
- **Transisi Lifecycle**: `DRAFT` (`journal_number = null`) → `POST /api/workspaces/{workspace}/journals/{journal}/post` → `POSTED` (`journal_number`, `posted_by`, `posted_at` terisi atomik). Jurnal `POSTED` tidak dapat diposting ulang (`422`).
- **Imutabilitas Berlapis**:
  - `JournalEntryService::updateDraft()` dan `deleteDraft()` menolak jurnal non-`DRAFT` dengan `422 Unprocessable Entity`.
  - Model `JournalEntry` dan `JournalEntryLine` menegakkan proteksi *booted hook* (`LogicException`) terhadap `UPDATE` dan `DELETE` pada header berstatus `POSTED` maupun `INSERT`/`UPDATE`/`DELETE` pada baris milik jurnal `POSTED`.
  - Koreksi jurnal `POSTED` akan dilakukan melalui mekanisme *Reversal Journal* pada Phase 6C.

### 3. Penomoran Jurnal & Concurrency (`journal_sequences`)
- Tabel `journal_sequences` menyimpan `(workspace_id, year, last_number)` dengan constraint `UNIQUE (workspace_id, year)`.
- Penomoran bersifat independen per workspace dan di-reset per tahun kalender `journal_date` (`JRN-YYYY-000001`).
- `JournalNumberGenerator::nextNumber()` berjalan di dalam `DB::transaction()` aktif dengan pola `insertOrIgnore` + `SELECT ... FOR UPDATE` (`lockForUpdate()`), sehingga:
  - Dua request posting bersamaan tidak pernah menghasilkan nomor duplikat.
  - Dua request posting bersamaan pada jurnal yang sama tidak pernah memposting dua kali (penerima kunci kedua melihat status sudah `POSTED` dan ditolak).
  - Bila langkah posting mana pun gagal, seluruh transaksi di-rollback sehingga `last_number` tidak pernah melompat atau tertinggal dalam kondisi tidak konsisten.

### 4. Strategi Idempotency (`Idempotency-Key`)
- Endpoint `POST /api/workspaces/{workspace}/journals/{journal}/post` menerima header opsional `Idempotency-Key` (maks 150 karakter, tervalidasi oleh `PostJournalRequest`).
- Tabel `idempotency_keys` mengikat keunikan pada `(workspace_id, user_id, endpoint, idempotency_key)` dan hanya menyimpan `request_hash` (SHA-256 terkanonisasi dari `workspace_id`, `journal_id`, dan payload body), referensi resource, `response_status`, dan `response_payload` (tanpa menyimpan header auth/cookie/secret).
- Pengulangan request dengan `Idempotency-Key` dan `request_hash` yang sama mengembalikan response asli (`200 OK`) beserta header `X-Idempotent-Replayed: true` tanpa memposting ulang.
- Penggunaan `Idempotency-Key` yang sama untuk jurnal atau payload berbeda ditolak dengan `409 Conflict`.
- Bila eksekusi posting gagal (misalnya validasi saldo atau periode tertutup), transaksi di-rollback sehingga kunci idempotency tidak tertinggal dalam status gagal dan dapat digunakan kembali setelah draft diperbaiki.

### 5. Kontrak Integrasi Periode Akuntansi (Phase 10)
- `App\Contracts\AccountingPeriodGuard::assertDateIsPostable(Workspace $workspace, CarbonInterface $journalDate)` dipanggil di dalam transaksi posting sebelum penomoran dan penyimpanan status `POSTED`.
- Sebelum Phase 10, `AppServiceProvider` mengikat kontrak ini ke `AllowAllPeriodGuard` (no-op). Pada Phase 10 (*Financial Period Closing*), binding diganti dengan implementasi yang memeriksa tabel periode akuntansi workspace pada zona waktu `Asia/Jakarta` dan melempar `ValidationException` jika periode berstatus `CLOSED`.

### 6. Endpoint & Otorisasi Posting
- `POST /api/workspaces/{workspace}/journals/{journal}/post` (middleware `auth:sanctum`, `JournalEntryPolicy@post`, `WorkspacePolicy@manageFinancialRecords`):
  - `OWNER`, `ADMIN`, dan `MEMBER` dapat memposting jurnal pada workspace tempat mereka menjadi anggota.
  - `VIEWER` dan non-anggota ditolak (`403 Forbidden`); ID jurnal milik workspace lain pada URL workspace aktif ditolak (`404 Not Found`).

---

## 15. Reversal Jurnal, Integritas Akuntansi & Jejak Audit (Phase 6C)

### 1. Model Data & Relasi Reversal (`journal_entries`)
Tabel `journal_entries` diperluas dengan tiga kolom siklus hidup pembalikan:
- `reversal_of_id` (`UUID`, nullable, self-referential FK ke `journal_entries.id`, `ON DELETE RESTRICT`, partial unique index `UNIQUE (reversal_of_id) WHERE reversal_of_id IS NOT NULL`, `CHECK (reversal_of_id IS NULL OR reversal_of_id <> id)`).
- `reversed_at` (`TIMESTAMPTZ`, nullable — waktu pembalikan pada jurnal asal).
- `reversed_by` (`UUID`, nullable, FK ke `users.id`, `ON DELETE RESTRICT`).

Relasi model `JournalEntry`:
- `reverses()` (`BelongsTo`) — jurnal asal yang dibalik oleh jurnal pembalik.
- `reversalJournal()` (`HasOne`) — jurnal pembalik yang merujuk ke jurnal asal.
- `reverser()` (`BelongsTo`) — pengguna yang melakukan pembalikan.

Aturan integritas & imutabilitas:
- Jurnal asal tetap berstatus `POSTED` dengan `journal_date`, `journal_number`, `total_debit`, `total_credit`, dan seluruh `journal_entry_lines` tidak berubah sama sekali.
- `JournalEntry::booted()` hanya mengizinkan satu kali pengisian `reversed_at` dan `reversed_by` pada jurnal `POSTED` yang belum memiliki metadata pembalikan; seluruh kolom akuntansi dan pengubahan ulang tetap ditolak (`LogicException`).
- Respons API menampilkan `derived_state = "DIBALIKKAN"` dan `is_reversed = true` pada jurnal asal tanpa mengganti status `POSTED`.

### 2. Arsitektur Layanan Pembalikan (`JournalReversalService`)
`JournalReversalService::reverse()` dijalankan melalui `IdempotencyService::execute()` (`endpoint = journals.reverse`) di dalam satu `DB::transaction()`:
1. Mengunci baris jurnal asal dengan `lockForUpdate()`.
2. Memastikan jurnal berstatus `POSTED`, bukan jurnal pembalik (`reversal_of_id === null`), dan belum pernah dibalikkan (`reversed_at === null` serta belum ada `reversalJournal`).
3. Memuat seluruh baris jurnal asal berurutan (`line_number`).
4. Membuat jurnal pembalik baru bertanggal `reversal_date`, deskripsi memuat nomor asal dan `reason`, `reference_number` merujuk nomor jurnal asal, `reversal_of_id` menunjuk jurnal asal, serta baris dengan `debit` dan `credit` terbalik tepat pada akun COA yang sama.
5. Memposting jurnal pembalik melalui `JournalPostingService::postWithinTransaction()`, yang otomatis menerapkan `AccountingPeriodGuard` pada `reversal_date`, validasi `JournalValidationService`, penomoran `JRN-YYYY-XXXXXX`, status `POSTED`, dan audit `JOURNAL_POSTED`.
6. Menyimpan `reversed_at` dan `reversed_by` pada jurnal asal.
7. Mencatat event `JOURNAL_REVERSED` melalui `JournalAuditService`.

Bila langkah mana pun gagal, seluruh perubahan (jurnal pembalik, penomoran, metadata, audit, dan kunci idempotency) di-rollback secara atomik.

### 3. Struktur Jejak Audit Jurnal (`journal_audit_events`)
Tabel *append-only* `journal_audit_events` mencatat seluruh peristiwa siklus hidup jurnal:
- Kolom: `id` (`UUID`), `workspace_id` (`UUID` FK `cascadeOnDelete`), `journal_id` (`UUID`, tanpa cascade delete agar log `JOURNAL_DELETED` tetap bertahan), `event_type` (`JOURNAL_CREATED`, `JOURNAL_UPDATED`, `JOURNAL_DELETED`, `JOURNAL_POSTED`, `JOURNAL_REVERSED`), `actor_id` (`UUID` FK `restrictOnDelete`), `event_timestamp` (`TIMESTAMPTZ`), `metadata` (`JSON` tersanitasi tanpa token/password/secret), `created_at`.
- `JournalAuditEvent::booted()` memblokir `UPDATE` dan `DELETE` (`LogicException`) agar riwayat audit tidak dapat dimodifikasi atau dihapus lewat layer aplikasi.

### 4. Endpoint API Pembalikan & Respons Detail
- `POST /api/workspaces/{workspace}/journals/{journal}/reverse` (`auth:sanctum`, `JournalEntryPolicy@reverse`, `OWNER` / `ADMIN` / `MEMBER`; `VIEWER` ditolak `403`):
  - Body wajib: `reversal_date` (`YYYY-MM-DD`) dan `reason` (3–500 karakter).
  - Mendukung header `Idempotency-Key` (replay `201 Created` + `X-Idempotent-Replayed: true`; konflik payload/target mengembalikan `409 Conflict`).
  - Mengembalikan `original_journal` dan `reversal_journal` beserta `journal_number` pembalik.
- Respons detail/daftar `JournalEntryResource` menyertakan `status`, `derived_state`, `is_reversed`, `is_reversal`, `reversal_of_id`, `original_journal` (ringkasan flat tanpa rekursi), `reversal_journal_id`, `reversal_journal` (ringkasan flat), `reversed_at`, `reversed_by`, `journal_number`, dan `posted_at`.

---

## 16. Fondasi Transaksi Keuangan (Phase 7A)

### 1. Arsitektur & Model Data (`financial_transactions`)
Modul transaksi berfungsi sebagai lapisan bisnis di atas Accounting Engine (`JournalEntryService` & `JournalPostingService`) tanpa menduplikasi logika pembukuan ataupun menyimpan saldo manual:
- Tabel `financial_transactions`:
  - `id` (`UUID`, primary key), `workspace_id` (`UUID` FK `cascadeOnDelete`).
  - `transaction_number` (`VARCHAR(50)`, nullable, format `TRX-YYYY-000001`, unique partial index `(workspace_id, transaction_number) WHERE transaction_number IS NOT NULL`).
  - `transaction_type` (`INCOME`, `EXPENSE`, `TRANSFER`), `transaction_date` (`DATE`), `amount` (`NUMERIC(20, 2)`, `CHECK (amount > 0)`).
  - Relasi master data (`ON DELETE RESTRICT`): `category_id`, `cash_bank_account_id`, `source_account_id`, `destination_account_id`, `payment_method_id`, `related_party_id`.
  - Relasi jurnal (`ON DELETE RESTRICT`, partial unique index `WHERE journal_entry_id IS NOT NULL`): `journal_entry_id`.
  - `description`, `reference_number`, `status` (`DRAFT`, `POSTED`), `created_by`, `posted_by`, `posted_at`, `created_at`, `updated_at`.
- Penomoran independen menggunakan `transaction_sequences` (`UNIQUE (workspace_id, year)`) via `TransactionNumberGenerator` dengan `insertOrIgnore` + `lockForUpdate()`. Nomor dibuat saat pembuatan draft sehingga penghapusan draft maupun concurrency tidak pernah memicu nomor duplikat dan tidak berbenturan dengan seri jurnal `JRN-YYYY-000001`.
- Jejak audit transaksi disimpan secara *append-only* pada `transaction_audit_events` (`TRANSACTION_CREATED`, `TRANSACTION_UPDATED`, `TRANSACTION_DELETED`, `TRANSACTION_POSTED`) melalui `TransactionAuditService`.

### 2. Siklus Hidup & Integrasi Accounting Engine
- **Draft (`DRAFT`)**: Dapat dibuat, dilihat, diubah, dan dihapus (`FinancialTransactionService`). Draft tidak menghasilkan entri jurnal dan tidak memengaruhi saldo akuntansi.
- **Posting (`TransactionPostingService::post()`)**: Berjalan melalui `IdempotencyService::execute()` (`endpoint = transactions.post`) di dalam satu `DB::transaction()` flat (tanpa nested transaction):
  1. Mengunci baris transaksi (`lockForUpdate()`) dan memverifikasi `status === DRAFT` serta `journal_entry_id === null`.
  2. Memvalidasi ulang seluruh master data via `TransactionValidationService`.
  3. Membangun 2 baris jurnal sesuai pemetaan dan memanggil `JournalEntryService::createDraftWithinTransaction()`.
  4. Memposting jurnal melalui `JournalPostingService::postWithinTransaction()` (menjalankan `AccountingPeriodGuard`, validasi keseimbangan eksak `DecimalAmount`, penomoran `JRN-YYYY-XXXXXX`, status `POSTED`, serta audit jurnal `JOURNAL_CREATED` & `JOURNAL_POSTED`).
  5. Menautkan `journal_entry_id`, menetapkan `status = POSTED`, `posted_by`, `posted_at`, serta menulis audit `TRANSACTION_POSTED`.
- **Imutabilitas**: Transaksi berstatus `POSTED` ditolak untuk edit/hapus baik di `FinancialTransactionService` (`422`) maupun di hook `FinancialTransaction::booted()` (`LogicException`). Koreksi transaksi `POSTED` dilakukan dengan membalikkan jurnal tertaut melalui Phase 6C tanpa mengubah transaksi asal.

### 3. Pemetaan Jurnal per Jenis Transaksi
| Jenis Transaksi | Debit (COA) | Kredit (COA) | Aturan Utama |
| :--- | :--- | :--- | :--- |
| **INCOME** | COA `ASSET` dari `cash_bank_account_id` | COA `INCOME` dari `category_id` | Kategori aktif `INCOME` tertaut COA `INCOME`, Kas/Bank aktif, Metode Pembayaran aktif, Pihak Terkait opsional |
| **EXPENSE** | COA `EXPENSE` dari `category_id` | COA `ASSET` dari `cash_bank_account_id` | Kategori aktif `EXPENSE` tertaut COA `EXPENSE`, Kas/Bank aktif, Metode Pembayaran aktif, Pihak Terkait opsional |
| **TRANSFER** | COA `ASSET` dari `destination_account_id` | COA `ASSET` dari `source_account_id` | Kedua akun Kas/Bank aktif & berbeda (`source <> destination`), tanpa kategori `INCOME`/`EXPENSE`, tidak memengaruhi total aset maupun laba/rugi |

### 4. Endpoint API Transaksi (`apps/api/routes/api.php`)
Seluruh endpoint dilindungi `auth:sanctum`, terikat `{workspace}`, dan menerapkan `FinancialTransactionPolicy` (`OWNER`, `ADMIN`, `MEMBER` dapat mengelola & memposting; `VIEWER` bersifat baca-saja; lintas workspace ditolak `403`/`404`):
- `GET /api/workspaces/{workspace}/transactions/income` & `POST /api/workspaces/{workspace}/transactions/income`
- `GET /api/workspaces/{workspace}/transactions/expense` & `POST /api/workspaces/{workspace}/transactions/expense`
- `GET /api/workspaces/{workspace}/transactions/transfer` & `POST /api/workspaces/{workspace}/transactions/transfer`
- `GET /api/workspaces/{workspace}/transactions/{transaction}` — Detail transaksi beserta relasi master data (nomor rekening di-masking) & ringkasan jurnal tertaut.
- `PUT /api/workspaces/{workspace}/transactions/{transaction}` — Pembaruan draft transaksi.
- `DELETE /api/workspaces/{workspace}/transactions/{transaction}` — Penghapusan draft transaksi.
- `POST /api/workspaces/{workspace}/transactions/{transaction}/post` — Posting atomik transaksi (mendukung header `Idempotency-Key` dengan replay `X-Idempotent-Replayed: true` dan `409 Conflict` bila payload berbeda).

Contoh payload:
```json
// POST /api/workspaces/{workspace}/transactions/income
{
  "transaction_date": "2026-12-21",
  "amount": "2500000.75",
  "category_id": "<uuid-kategori-income>",
  "cash_bank_account_id": "<uuid-kas-bank>",
  "payment_method_id": "<uuid-metode-pembayaran>",
  "related_party_id": "<uuid-opsional>",
  "description": "Pembayaran proyek Desember",
  "reference_number": "INV-2026-12"
}

// POST /api/workspaces/{workspace}/transactions/transfer
{
  "transaction_date": "2026-12-21",
  "amount": "500000.00",
  "source_account_id": "<uuid-kas-asal>",
  "destination_account_id": "<uuid-bank-tujuan>",
  "description": "Setor tunai ke bank"
}
```

---

## 17. Arsitektur Frontend Manajemen Transaksi & Jurnal Umum (Phase 7B)

Antarmuka manajemen transaksi berada pada aplikasi Next.js App Router (`apps/web`) dengan bahasa Indonesia penuh, format mata uang IDR (`id-ID`), format tanggal `DD/MM/YYYY`, dan zona waktu `Asia/Jakarta`:

### 1. Navigasi & Rute Transaksi (`apps/web/lib/navigation.ts`)
Grup menu **Transaksi** pada sidebar menyajikan lima sub-menu utama:
- **Pemasukan** (`/transactions/income`) — Form pencatatan transaksi `INCOME` menggunakan kategori bertipe `INCOME`, akun Kas & Bank aktif, metode pembayaran aktif, dan pihak terkait opsional.
- **Pengeluaran** (`/transactions/expense`) — Form pencatatan transaksi `EXPENSE` menggunakan kategori bertipe `EXPENSE`, akun Kas & Bank aktif, metode pembayaran aktif, dan pihak terkait opsional.
- **Transfer** (`/transactions/transfer`) — Form pemindahan dana antar akun Kas & Bank aktif dalam workspace yang sama (memvalidasi `source_account_id !== destination_account_id` dan jumlah `> 0`, tanpa kolom kategori pemasukan/pengeluaran).
- **Jurnal Umum** (`/journals`) — Daftar jurnal manual & jurnal otomatis transaksi beserta form buat/edit draft jurnal double-entry (`JournalLinesEditor`), indikator keseimbangan `Seimbang` / `Belum Seimbang`, detail baris jurnal modal (`?detail=<journal_id>`), serta metadata jurnal pembalik (`Dibalikkan` / `Pembalik`).
- **Daftar Transaksi** (`/transactions`) & **Detail Transaksi** (`/transactions/[id]`) — Tabel ber-tab (`Pemasukan`, `Pengeluaran`, `Transfer`) dengan pencarian, filter status (`DRAFT`/`POSTED`), rentang tanggal, paginasi, aksi cepat `Posting` & `Hapus`, serta halaman detail transaksi (`TransactionDetailView`) yang menautkan ke jurnal terposting.

### 2. Penanganan Input Mata Uang & Presisi Desimal (`apps/web/lib/format.ts`, `apps/web/lib/transactions.ts`)
- Komponen `CurrencyInput` memformat tampilan Rupiah dan menyimpan nilai string desimal yang valid untuk dikirim ke backend.
- Perhitungan subtotal, total debit, total kredit, selisih jurnal (`calculateJournalBalance`), dan perbandingan jumlah (`> 0`, `totalDebit === totalCredit`) memakai aritmetika `BigInt` berbasis sen (`parseDecimalToCents`, `sumDecimalStrings`, `diffDecimalStrings`, `compareDecimalStrings`) sehingga bebas error pembulatan floating-point JavaScript.

### 3. Integrasi API, Konfirmasi Posting & Idempotensi (`apps/web/lib/api-client.ts`)
- Seluruh permintaan data melalui `useWorkspaceQuery` yang membatalkan request lama (`AbortController`) dan membersihkan cache state secara instan saat workspace aktif berganti.
- Aksi `Simpan Draft` memanggil `POST` / `PUT` tanpa memposting jurnal, sedangkan `Simpan dan Posting` / `Posting Jurnal` selalu menampilkan `PostingConfirmationDialog` dan mengirimkan header `Idempotency-Key` (`generateIdempotencyKey()`) agar pengulangan request akibat retry jaringan aman dan tidak menimbulkan posting ganda.
- Penanganan status `401` memicu `refreshUser()`, sedangkan error validasi `422` dan konflik `409` ditampilkan langsung dalam bahasa Indonesia.

### 4. Perilaku UI Berbasis Peran / RBAC (`apps/web/lib/roles.ts`)
- `canActorManageTransactions(role)` mengizinkan `OWNER`, `ADMIN`, dan `MEMBER` untuk membuat transaksi/jurnal, mengubah draft, menghapus draft, serta melakukan posting.
- `VIEWER` bersifat baca-saja: tombol buat transaksi/jurnal, edit draft, hapus draft, dan posting disembunyikan/dinonaktifkan, dan akses langsung ke rute formulir menampilkan pemberitahuan baca-saja (otorisasi akhir tetap ditegakkan oleh policy backend).

---

## 18. Daftar Transaksi Terpadu, Detail Akuntansi & Integrasi (Phase 7C)

### 1. Endpoint Daftar Transaksi Terpadu (`GET /api/workspaces/{workspace}/transactions`)
- Menggabungkan `financial_transactions` (`INCOME`, `EXPENSE`, `TRANSFER`) dan entri `journal_entries` standalone (`GENERAL_JOURNAL` yang tidak terhubung dengan `financial_transactions.journal_entry_id`) melalui `UnifiedTransactionService` menggunakan `UNION ALL` di level database sehingga tidak pernah menduplikasi jurnal otomatis transaksi.
- **Parameter Query Terdukung** (`ListUnifiedTransactionsRequest`):
  - `search` — mencari nomor transaksi/jurnal, keterangan, nomor referensi, dan nama pihak terkait.
  - `type` — `INCOME`, `EXPENSE`, `TRANSFER`, `GENERAL_JOURNAL`.
  - `status` — `DRAFT`, `POSTED`, `REVERSED` (`REVERSED` merupakan kondisi turunan untuk transaksi `POSTED` yang jurnalnya memiliki `reversed_at IS NOT NULL`, tanpa mengubah kolom `status` asli di database).
  - `date_from`, `date_to` (`YYYY-MM-DD`).
  - `min_amount`, `max_amount` (perbandingan numerik eksak `NUMERIC(20,2)`).
  - `category_id`, `cash_bank_account_id` (mencakup kas/bank utama serta akun asal/tujuan transfer), `related_party_id`, `created_by`.
  - `sort_by` (allowlist: `transaction_date`, `created_at`, `amount`, `transaction_number`, `transaction_type`, `status`), `sort_direction` (`asc`/`desc`), `page`, `per_page` (`1..100`).
- **Efisiensi Query & Indeks**:
  - Migrasi `2026_12_23_000001_add_unified_list_indexes_to_transactions_and_journals` menambahkan indeks `(workspace_id, amount)` pada `financial_transactions` serta `(workspace_id, total_debit)` dan `(workspace_id, reversed_at)` pada `journal_entries`.
  - Endpoint daftar melakukan batch eager-loading tanpa memuat koleksi `lines` jurnal lengkap (ringkasan akun jurnal umum diambil lewat satu query agregasi ringkas); baris jurnal lengkap hanya dimuat pada endpoint detail (`GET /transactions/{id}` dan `GET /journals/{id}`).

### 2. Struktur Detail Transaksi & Informasi Pembalikan
- Halaman `/transactions/[id]` menampilkan detail lengkap untuk transaksi keuangan (`TransactionDetailView`) maupun jurnal umum standalone (`?source=journal` via `GeneralJournalDetailView`):
  - Informasi umum (nomor, jenis, tanggal, status, referensi, keterangan, pembuat, tanggal buat, poster, tanggal posting).
  - Rincian finansial per jenis (kategori, kas/bank, metode pembayaran, pihak terkait, atau akun asal & tujuan transfer) maupun baris jurnal debit/kredit untuk `GENERAL_JOURNAL`.
  - Informasi akuntansi (`journal_number`, `journal_date`, `status`, `total_debit`, `total_credit`, tabel baris debit/kredit, serta tautan **Lihat Jurnal**).
  - Panel **Informasi Pembalikan Jurnal** tampil hanya bila jurnal telah dibalikkan (`is_reversed === true`), menampilkan nomor transaksi asal, nomor jurnal asal, nomor jurnal pembalik bertautan, tanggal pembalikan, pengguna pembalik (`reverser.name`), dan alasan pembalikan (`reversal_reason` dari `journal_audit_events`).
- **Aksi Berbasis Status & RBAC**:
  - `DRAFT` (`OWNER`/`ADMIN`/`MEMBER`): Detail, Ubah Draft, Hapus Draft, Posting Draft (`VIEWER` hanya Detail).
  - `POSTED` & `REVERSED` (semua peran): hanya baca (Detail, Lihat Jurnal Asal, dan Lihat Jurnal Pembalik bila dibalikkan); aksi ubah/hapus langsung selalu ditolak.

---

## 19. Manajemen Aset Non-Kas & Kewajiban Backend (Phase 8A)

Modul Aset & Kewajiban membedakan secara tegas antara akun **Kas & Bank** (diatur saldo jurnal Phase 5B), **Aset Non-Kas** (`assets` & `asset_events`), dan **Kewajiban** (`liabilities` & `liability_events`):

### 1. Skema Data & Integritas (`assets`, `asset_events`, `liabilities`, `liability_events`)
- Seluruh nominal moneter menggunakan `NUMERIC(20,2)` (`bcadd`, `bcsub`, `bccomp` via `DecimalAmount`), dan `interest_rate` pada kewajiban menggunakan `NUMERIC(7,4)`.
- **Pemisahan Nilai Pasar vs Nilai Tercatat Akuntansi pada Aset**:
  - `acquisition_cost`: biaya perolehan awal.
  - `current_value`: estimasi nilai pasar saat ini (dapat diperbarui melalui `PUT /assets/{asset}` tanpa menghasilkan jurnal revaluasi otomatis maupun mengubah nilai tercatat akuntansi).
  - `carrying_amount`: nilai tercatat buku akuntansi yang hanya berubah melalui peristiwa berjurnal (`ACQUISITION`, `VALUE_ADJUSTMENT`, `DISPOSAL`) atau pembalikan jurnal Phase 6C.
- **Pencegahan Hapus Fisik**: Model `Asset` dan `Liability` memblokir penghapusan fisik (`LogicException`) apabila telah memiliki riwayat akuntansi (`opening_journal_entry_id` atau peristiwa berjurnal); `AssetEvent` dan `LiabilityEvent` yang telah tertaut ke jurnal bersifat immutable.

### 2. Pendaftaran Historis vs Pengakuan Saldo Awal vs Perolehan/Pengakuan Baru
- **`HISTORICAL` (`is_historical = true`)**: mencatat informasi aset/kewajiban sebagai referensi tanpa membuat jurnal akuntansi dan menjaga `carrying_amount` / `outstanding_amount` tetap `0.00`.
- **`OPENING_BALANCE`**: wajib menyertakan `effective_date` dan `counterpart_coa_id` (misalnya akun Ekuitas Saldo Awal), membuat serta memposting satu jurnal pembukaan seimbang melalui `JournalEntryService` + `JournalPostingService`, dan menautkan `opening_journal_entry_id` (unik, mencegah pengakuan saldo awal ganda).
- **`ACQUISITION` (Aset) / `RECOGNITION` (Kewajiban)**: mencatat peristiwa awal sekaligus memposting jurnal seimbang.

### 3. Pemetaan Jurnal Akuntansi
- **Perolehan Aset via Kas/Bank**: Debit COA Aset, Kredit COA Kas & Bank.
- **Perolehan Aset via Kewajiban (`liability_id` / COA Kewajiban)**: Debit COA Aset, Kredit COA Kewajiban (bila tertaut ke entitas `Liability`, peristiwa kewajiban dan penambahan `outstanding_amount` ikut disinkronkan dalam satu jurnal gabungan yang sama tanpa duplikasi).
- **Penyesuaian Nilai Aset (`VALUE_ADJUSTMENT`)**: `INCREASE` → Debit COA Aset / Kredit COA Lawan; `DECREASE` → Debit COA Lawan / Kredit COA Aset.
- **Pelepasan Aset (`DISPOSAL`)**: mempertahankan baris aset dengan status `DISPOSED`, mencatat `disposed_at`, memblokir perolehan atau penyesuaian berikutnya, dan menghapusbukukan sisa `carrying_amount` (Debit COA Lawan Pelepasan, Kredit COA Aset).
- **Pengakuan Awal Kewajiban (`INITIAL_RECOGNITION`)**: Debit COA Lawan (Kas/Bank, Aset, Beban, atau Ekuitas), Kredit COA Kewajiban.
- **Pembayaran Kewajiban (`REPAYMENT`)**: Debit COA Kewajiban (`principal_amount` ≤ `outstanding_amount`), Debit COA Beban Bunga `EXPENSE` (`interest_amount` jika > 0), Kredit COA Kas & Bank (`principal + interest`). Bila sisa pokok menjadi `0.00`, status otomatis menjadi `PAID_OFF`.

### 4. Sinkronisasi Saldo & Perilaku Pembalikan Phase 6C (`AssetLiabilitySyncService`)
- `Asset::carrying_amount` serta `Liability::outstanding_amount` dan `status` dihitung ulang dari baris `journal_entry_lines` berstatus `POSTED` dengan `reversed_at IS NULL` (baik saat pencatatan peristiwa baru maupun secara atomik di dalam `JournalReversalService` setelah pembalikan Phase 6C), sehingga saldo tidak pernah menyimpang dari riwayat jurnal.

### 5. Endpoint API, RBAC, Idempotensi & Audit
- **Aset**: `GET/POST /api/workspaces/{workspace}/assets`, `GET/PUT /assets/{asset}`, `GET/POST /assets/{asset}/events`, `POST /assets/{asset}/dispose`.
- **Kewajiban**: `GET/POST /api/workspaces/{workspace}/liabilities`, `GET/PUT /liabilities/{liability}`, `GET/POST /liabilities/{liability}/events`, `POST /liabilities/{liability}/repayments`.
- Mutasi mendukung header `Idempotency-Key` (`IdempotencyService`), dilindungi `AssetPolicy` / `LiabilityPolicy` (`OWNER`, `ADMIN`, `MEMBER` mengelola; `VIEWER` baca-saja), dan dicatat ke `asset_audit_events` serta `liability_audit_events` secara append-only.

---

## 20. Budget Management & Savings Goals Backend (Phase 8B)

### 1. Struktur Budget & Budget Items (`budgets`, `budget_items`, `budget_sequences`, `budget_audit_events`)
- `budgets`: nomor urut per workspace & tahun (`BDG-YYYY-000001`), nama, deskripsi, `period_type` (`MONTHLY` / `YEARLY`), `start_date`, `end_date` (`end_date >= start_date`), `status` (`DRAFT` / `ACTIVE` / `CLOSED`), `activated_at`, `closed_at`, `created_by`.
- `budget_items`: terikat `budget_id`, `category_id` (unik per budget, wajib kategori aktif bertipe `EXPENSE` pada workspace yang sama), `planned_amount NUMERIC(20,2) > 0`, `description`.
- **Siklus Hidup**: `DRAFT` dapat diubah & dihapus; aktivasi mensyaratkan minimal satu item valid; `ACTIVE` dapat dimodifikasi dengan audit log dan tidak boleh dihapus; `CLOSED` bersifat final (header dan item tidak dapat diubah atau dihapus).

### 2. Aturan Perhitungan Actual & Pencegahan Overlap
- `BudgetRealizationService` menghitung realisasi secara deterministik memakai aritmetika `bcmath` tanpa float:
  - `Actual`: jumlah `financial_transactions.amount` bertipe `EXPENSE` berstatus `POSTED`, ber-`category_id` sesuai item, ber-`transaction_date` dalam `[start_date, end_date]`, dan jurnal tertaut (`journal_entry_id`) berstatus `POSTED` dengan `reversed_at IS NULL` (transaksi `DRAFT`, `INCOME`, `TRANSFER`, `General Journal` manual, serta transaksi yang telah dibalikkan via Phase 6C tidak dihitung sebagai beban realisasi bersih, tanpa double counting antara tabel transaksi dan jurnal).
  - `Remaining = Planned Amount - Actual`, `Usage Percentage = (Actual / Planned) * 100`.
  - Status realisasi: `ON_TRACK` (`< 80%`), `WARNING` (`80% s.d. 100%`), `OVER_BUDGET` (`actual > planned`).
- **Aturan Overlap Budget**: Dua budget berstatus `ACTIVE` pada workspace yang sama dilarang memiliki `category_id` yang sama pada rentang tanggal yang bertumpang tindih (`start_date <= other.end_date AND end_date >= other.start_date`), divalidasi saat aktivasi, pembaruan periode budget aktif, serta penambahan/pembaruan item budget aktif.

### 3. Struktur Savings Goals & Contributions (`savings_goals`, `savings_goal_contributions`, `savings_goal_sequences`, `savings_goal_audit_events`)
- `savings_goals`: nomor urut (`SVG-YYYY-000001`), nama, deskripsi, `target_amount NUMERIC(20,2) > 0`, `start_date`, `target_date` (opsional, `>= start_date`), `status` (`ACTIVE` / `PAUSED` / `COMPLETED` / `CANCELLED`). Goal dengan histori kontribusi tidak boleh dihapus secara permanen.
- `savings_goal_contributions`: `contribution_date` (`>= goal.start_date`), `amount NUMERIC(20,2) > 0` (`<= remaining_target`), opsional `transfer_transaction_id`, `status` (`VALID` / `CANCELLED` / `INVALIDATED_BY_REVERSAL`).
- **Hubungan Kontribusi dengan Transfer & Non-Jurnal**:
  - Pencatatan kontribusi **tidak** membuat entri jurnal baru dan **tidak** mengubah saldo kas/bank secara langsung.
  - Jika `transfer_transaction_id` disertakan, transaksi wajib berasal dari workspace yang sama, bertipe `TRANSFER`, berstatus `POSTED`, jurnalnya belum dibalikkan, `contribution_date >= transfer.transaction_date`, `transfer.amount >= contribution.amount`, serta belum dipakai oleh kontribusi `VALID` lain (`sgc_valid_transfer_unique`).
  - Jika jurnal transfer dibalikkan melalui Phase 6C (`JournalReversalService`), kontribusi tertaut otomatis ditandai `INVALIDATED_BY_REVERSAL` beserta audit event `SAVINGS_CONTRIBUTION_CANCELLED`, dan status goal `COMPLETED` otomatis kembali menjadi `ACTIVE` apabila total simpanan turun di bawah target.

### 4. Endpoint API, Audit & Isolasi Workspace
- **Budget**: `GET/POST /api/workspaces/{workspace}/budgets`, `GET/PUT/DELETE /budgets/{budget}`, `POST /budgets/{budget}/activate`, `POST /budgets/{budget}/close`, `GET/POST /budgets/{budget}/items`, `PUT/DELETE /budgets/{budget}/items/{item}`, `GET /budgets/{budget}/realization`.
- **Savings Goals**: `GET/POST /api/workspaces/{workspace}/savings-goals`, `GET/PUT/DELETE /savings-goals/{goal}`, `POST /savings-goals/{goal}/pause`, `POST /savings-goals/{goal}/resume`, `GET/POST /savings-goals/{goal}/contributions`, `POST /savings-goals/{goal}/contributions/{contribution}/cancel`, `GET /savings-goals/{goal}/progress`.
- Dilindungi `BudgetPolicy` dan `SavingsGoalPolicy` (`OWNER`, `ADMIN`, `MEMBER` mengelola; `VIEWER` baca-saja), isolasi ketat per `{workspace}`, dan log audit append-only pada `budget_audit_events` dan `savings_goal_audit_events`.
