import { PageContainer } from "@/components/layout/page-container";

export default function AppLoading() {
  return (
    <PageContainer
      title="Memuat halaman..."
      description="Menyiapkan tampilan antarmuka aplikasi."
      isLoading
    />
  );
}
