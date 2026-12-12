import { PlaceholderPanel } from "@/components/layout/placeholder-panel";

export default function MasterDataPage() {
  return (
    <PlaceholderPanel
      groupLabel="MENU UTAMA"
      title="Master Data"
      description="Pengelolaan Bagan Akun (Chart of Accounts) dan data referensi workspace."
      href="/master-data"
      plannedScope="Struktur Bagan Akun (Aset, Liabilitas, Ekuitas, Pendapatan, Beban) dan data referensi per workspace akan dibangun pada phase Master Data."
    />
  );
}
