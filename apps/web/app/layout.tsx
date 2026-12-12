import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "Sistem Akuntansi Keuangan Personal",
  description:
    "Kerangka aplikasi akuntansi keuangan personal berbasis double-entry accounting (IDR, Asia/Jakarta).",
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="id">
      <body className="min-h-screen bg-background font-sans text-foreground">
        {children}
      </body>
    </html>
  );
}
