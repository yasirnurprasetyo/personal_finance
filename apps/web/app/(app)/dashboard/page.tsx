import { PlaceholderPanel } from "@/components/layout/placeholder-panel";

export default function DashboardPage() {
  return (
    <PlaceholderPanel
      groupLabel="MENU UTAMA"
      title="Dashboard"
      description="Ringkasan kondisi keuangan personal dan aktivitas workspace aktif."
      href="/dashboard"
      plannedScope="Ringkasan saldo akun, arus kas periode berjalan, dan indikator keuangan utama akan ditambahkan setelah integrasi Accounting Engine."
    />
  );
}
