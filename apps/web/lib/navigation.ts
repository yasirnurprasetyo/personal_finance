import type { LucideIcon } from "lucide-react";
import {
  ArrowLeftRight,
  BookOpen,
  Database,
  FileBarChart2,
  LayoutDashboard,
  Settings,
  ShieldCheck,
  Users,
  Wallet,
} from "lucide-react";

export interface NavSubItem {
  label: string;
  href: string;
}

export interface NavItem {
  id: string;
  label: string;
  href: string;
  icon: LucideIcon;
  description: string;
  children?: NavSubItem[];
}

export interface NavGroup {
  title: string;
  items: NavItem[];
}

export const navigationGroups: NavGroup[] = [
  {
    title: "MENU UTAMA",
    items: [
      {
        id: "dashboard",
        label: "Dashboard",
        href: "/dashboard",
        icon: LayoutDashboard,
        description: "Ringkasan kondisi keuangan personal dan aktivitas workspace aktif.",
      },
      {
        id: "transactions",
        label: "Transaksi",
        href: "/transactions",
        icon: ArrowLeftRight,
        description: "Pencatatan pemasukan, pengeluaran, dan transfer antar akun.",
        children: [
          { label: "Semua Transaksi", href: "/transactions" },
          { label: "Pemasukan", href: "/transactions?jenis=pemasukan" },
          { label: "Pengeluaran", href: "/transactions?jenis=pengeluaran" },
          { label: "Transfer", href: "/transactions?jenis=transfer" },
        ],
      },
      {
        id: "journals",
        label: "Jurnal Umum",
        href: "/journals",
        icon: BookOpen,
        description: "Pencatatan entri jurnal double-entry secara langsung dan penyesuaian.",
      },
      {
        id: "master-data",
        label: "Master Data",
        href: "/master-data",
        icon: Database,
        description:
          "Pengelolaan Daftar Akun (COA), Kategori, Kas & Bank, Pihak Terkait, dan Metode Pembayaran per workspace.",
        children: [
          { label: "Daftar Akun (COA)", href: "/master-data/accounts" },
          { label: "Kategori", href: "/master-data/categories" },
          { label: "Kas & Bank", href: "/master-data/cash-bank" },
          { label: "Pihak Terkait", href: "/master-data/parties" },
          { label: "Metode Pembayaran", href: "/master-data/payment-methods" },
        ],
      },
      {
        id: "finance",
        label: "Keuangan",
        href: "/finance",
        icon: Wallet,
        description: "Pemantauan akun kas/bank, periode akuntansi, dan penutupan periode.",
        children: [
          { label: "Rekening & Kas", href: "/finance?bagian=rekening" },
          { label: "Periode Akuntansi", href: "/finance?bagian=periode" },
        ],
      },
      {
        id: "reports",
        label: "Laporan",
        href: "/reports",
        icon: FileBarChart2,
        description: "Buku Besar, Neraca Saldo, Laporan Laba Rugi, dan Neraca.",
        children: [
          { label: "Buku Besar", href: "/reports?jenis=buku-besar" },
          { label: "Neraca Saldo", href: "/reports?jenis=neraca-saldo" },
          { label: "Laba Rugi", href: "/reports?jenis=laba-rugi" },
          { label: "Neraca", href: "/reports?jenis=neraca" },
        ],
      },
    ],
  },
  {
    title: "PENGATURAN",
    items: [
      {
        id: "members",
        label: "Anggota",
        href: "/members",
        icon: Users,
        description: "Pengelolaan anggota yang memiliki akses ke workspace keuangan aktif.",
      },
      {
        id: "roles",
        label: "Hak Akses",
        href: "/roles",
        icon: ShieldCheck,
        description: "Pengaturan peran dan batasan izin operasional di dalam workspace.",
      },
      {
        id: "settings",
        label: "Pengaturan",
        href: "/settings",
        icon: Settings,
        description: "Konfigurasi preferensi workspace, mata uang IDR, dan zona waktu Asia/Jakarta.",
      },
    ],
  },
];

export const allNavItems: NavItem[] = navigationGroups.flatMap(
  (group) => group.items,
);

export function findNavItemByPath(pathname: string): NavItem | undefined {
  return allNavItems.find(
    (item) => pathname === item.href || pathname.startsWith(`${item.href}/`),
  );
}
