# Personal Finance Accounting System

Aplikasi pencatatan dan akuntansi keuangan personal berbasis **double-entry accounting** dengan dukungan **multi-user**, **multi-workspace**, mata uang **IDR**, antarmuka **Bahasa Indonesia**, dan zona waktu **Asia/Jakarta**.

## Struktur Repository

```text
personal-finance/
├── apps/
│   ├── web/                    # Frontend: Next.js App Router (TypeScript strict, Tailwind CSS, shadcn/ui)
│   └── api/                    # Backend: Laravel 13 REST API (Modular Monolith)
├── docs/                       # Spesifikasi, arsitektur, tech stack, dan panduan pengembangan
├── infrastructure/
│   └── docker/                 # Dockerfile pengembangan lokal
├── .github/
│   └── workflows/              # Konfigurasi CI/CD (phase berikutnya)
├── docker-compose.yml          # Orkestrasi layanan PostgreSQL, API, dan Web
└── README.md
```

## Prasyarat Lokal

- **Docker & Docker Compose** (disarankan), atau lingkungan native:
  - **PHP 8.3+** dengan ekstensi `pdo_pgsql`, `pgsql`, `bcmath`, `intl`, `mbstring`, `xml`, `zip`, `curl`
  - **Composer 2.x**
  - **Node.js 18.18+ / 20+** dan **pnpm**
  - **PostgreSQL 16**

## Menjalankan Secara Lokal

### 1. Menyiapkan Environment Variable

Salin file contoh environment tanpa menyimpan credential asli ke repository:

```bash
cp apps/api/.env.example apps/api/.env
cp apps/web/.env.example apps/web/.env.local
```

Sesuaikan kredensial PostgreSQL pada `apps/api/.env` (`DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).

#### Environment Variable Autentikasi SPA (Sanctum + CORS)
- Pada `apps/api/.env`:
  - `APP_URL=http://localhost:8000`
  - `SESSION_DRIVER=database`
  - `SESSION_DOMAIN=localhost`
  - `SESSION_HTTP_ONLY=true`
  - `SESSION_SAME_SITE=lax`
  - `SESSION_SECURE_COOKIE=false` *(ubah menjadi `true` pada HTTPS produksi)*
  - `CORS_ALLOWED_ORIGINS=http://localhost:3000,http://127.0.0.1:3000`
  - `SANCTUM_STATEFUL_DOMAINS=localhost:3000,127.0.0.1:3000`
- Pada `apps/web/.env.local`:
  - `NEXT_PUBLIC_API_URL=http://localhost:8000`

> **Catatan Lokal**: Gunakan hostname yang sama (`http://localhost:3000` dan `http://localhost:8000`) saat mengakses dari browser agar cookie sesi Sanctum (`SESSION_DOMAIN=localhost`) dan proteksi CSRF bekerja dengan benar.

### 2. Opsi A — Menggunakan Docker Compose

```bash
POSTGRES_PASSWORD=<password_lokal_anda> docker compose up -d postgres
docker compose up --build
```

### 3. Opsi B — Menjalankan Secara Native (Tanpa Docker)

1. Pastikan layanan **PostgreSQL** berjalan dan database telah dibuat sesuai konfigurasi `apps/api/.env`.
2. Jalankan backend Laravel:
   ```bash
   cd apps/api
   composer install
   php artisan key:generate
   php artisan migrate
   php artisan serve --host=localhost --port=8000
   ```
3. Jalankan frontend Next.js:
   ```bash
   cd apps/web
   pnpm install
   pnpm dev
   ```

## Verifikasi Awal

- **Backend Health Check**: `GET http://localhost:8000/api/health`
- **Frontend**: `http://localhost:3000` (otomatis mengarahkan ke `/login` jika belum terautentikasi)
