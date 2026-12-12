import { PlaceholderPanel } from "@/components/layout/placeholder-panel";

export default function JournalsPage() {
  return (
    <PlaceholderPanel
      groupLabel="MENU UTAMA"
      title="Jurnal Umum"
      description="Pencatatan entri jurnal double-entry secara langsung dan penyesuaian."
      href="/journals"
      plannedScope="Pencatatan jurnal umum multi-baris (debit = kredit), status posting, serta mekanisme reversal journal akan tersedia pada phase Accounting Engine."
    />
  );
}
