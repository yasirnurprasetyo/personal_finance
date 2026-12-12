import { CheckCircle2, Server } from "lucide-react";
import { Button } from "@/components/ui/button";
import { env } from "@/lib/env";

export default function HomePage() {
  return (
    <main className="mx-auto flex min-h-screen max-w-3xl flex-col justify-center px-6 py-16">
      <div className="rounded-lg border bg-card p-8 text-card-foreground shadow-sm">
        <div className="mb-4 inline-flex items-center gap-2 rounded-full bg-secondary px-3 py-1 text-xs font-medium text-secondary-foreground">
          <CheckCircle2 className="h-3.5 w-3.5" />
          <span>Phase 1B — Kerangka Aplikasi Siap</span>
        </div>

        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
          Sistem Akuntansi Keuangan Personal
        </h1>
        <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
          Fondasi aplikasi frontend Next.js (App Router, TypeScript strict,
          Tailwind CSS, shadcn/ui) yang terhubung ke backend Laravel 13 REST API
          dan database PostgreSQL.
        </p>

        <dl className="mt-6 grid gap-3 rounded-md border bg-muted/40 p-4 text-sm sm:grid-cols-2">
          <div>
            <dt className="text-muted-foreground">Alamat Backend API</dt>
            <dd className="mt-0.5 font-mono text-xs font-medium">
              {env.apiUrl}
            </dd>
          </div>
          <div>
            <dt className="text-muted-foreground">Mata Uang & Zona Waktu</dt>
            <dd className="mt-0.5 font-medium">IDR · {env.timezone}</dd>
          </div>
        </dl>

        <div className="mt-6 flex flex-wrap items-center gap-3">
          <Button asChild variant="default">
            <a
              href={`${env.apiUrl}/api/health`}
              target="_blank"
              rel="noreferrer"
            >
              <Server className="h-4 w-4" />
              Periksa Health Check API
            </a>
          </Button>
        </div>
      </div>
    </main>
  );
}
