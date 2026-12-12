import { PlaceholderPanel } from "@/components/layout/placeholder-panel";

export default function ReportsPage() {
  return (
    <PlaceholderPanel
      groupLabel="MENU UTAMA"
      title="Laporan"
      description="Buku Besar, Neraca Saldo, Laporan Laba Rugi, dan Neraca."
      href="/reports"
      plannedScope="Seluruh laporan keuangan double-entry (General Ledger, Trial Balance, Income Statement, Balance Sheet) akan dihitung oleh backend Laravel dan ditampilkan di sini."
    />
  );
}
