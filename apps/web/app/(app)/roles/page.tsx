import { PlaceholderPanel } from "@/components/layout/placeholder-panel";

export default function RolesPage() {
  return (
    <PlaceholderPanel
      groupLabel="PENGATURAN"
      title="Hak Akses"
      description="Pengaturan peran dan batasan izin operasional di dalam workspace."
      href="/roles"
      plannedScope="Konfigurasi otorisasi berbasis peran (Laravel Policies & Gates) per workspace akan ditambahkan pada phase keamanan dan akses."
    />
  );
}
