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
   php artisan serve --host=127.0.0.1 --port=8000
   ```
3. Jalankan frontend Next.js:
   ```bash
   cd apps/web
   pnpm install
   pnpm dev
   ```

## Verifikasi Awal

- **Backend Health Check**: `GET http://127.0.0.1:8000/api/health`
- **Frontend**: `http://localhost:3000`
