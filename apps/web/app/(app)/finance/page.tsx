import { PlaceholderPanel } from "@/components/layout/placeholder-panel";

export default function FinancePage() {
  return (
    <PlaceholderPanel
      groupLabel="MENU UTAMA"
      title="Keuangan"
      description="Pemantauan akun kas/bank, periode akuntansi, dan penutupan periode."
      href="/finance"
      plannedScope="Pengelolaan akun kas/dompet, posisi saldo per akun, dan kontrol penutupan periode keuangan akan tersedia pada phase selanjutnya."
    />
  );
}
