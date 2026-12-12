import { PlaceholderPanel } from "@/components/layout/placeholder-panel";

export default function SettingsPage() {
  return (
    <PlaceholderPanel
      groupLabel="PENGATURAN"
      title="Pengaturan"
      description="Konfigurasi preferensi workspace, mata uang IDR, dan zona waktu Asia/Jakarta."
      href="/settings"
      plannedScope="Pengaturan umum workspace, preferensi tampilan, dan informasi audit sistem akan tersedia pada phase pengembangan berikutnya."
    />
  );
}
