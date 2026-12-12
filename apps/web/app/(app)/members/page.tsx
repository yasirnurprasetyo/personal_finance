import { PlaceholderPanel } from "@/components/layout/placeholder-panel";

export default function MembersPage() {
  return (
    <PlaceholderPanel
      groupLabel="PENGATURAN"
      title="Anggota"
      description="Pengelolaan anggota yang memiliki akses ke workspace keuangan aktif."
      href="/members"
      plannedScope="Penambahan anggota workspace, status keanggotaan, dan manajemen kolaborasi multi-user akan dibangun pada phase Autentikasi & Workspace."
    />
  );
}
