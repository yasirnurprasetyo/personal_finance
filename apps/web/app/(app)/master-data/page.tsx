"use client";

import Link from "next/link";
import {
  ArrowRight,
  BookOpen,
  CreditCard,
  Landmark,
  Tags,
  Users,
} from "lucide-react";
import { MasterDataPageShell } from "@/components/master-data/master-data-page-shell";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";

const MASTER_DATA_MODULES = [
  {
    title: "Daftar Akun (COA)",
    description:
      "Kelola bagan akun akuntansi (Aset, Liabilitas, Ekuitas, Pendapatan, Beban) beserta hierarki induk-anak.",
    href: "/master-data/accounts",
    icon: BookOpen,
  },
  {
    title: "Kategori",
    description:
      "Klasifikasi kategori pemasukan dan pengeluaran beserta penautan opsional ke akun COA.",
    href: "/master-data/categories",
    icon: Tags,
  },
  {
    title: "Kas & Bank",
    description:
      "Kelola daftar kas tunai, rekening bank, dan e-wallet yang tertaut ke akun COA bertipe Aset.",
    href: "/master-data/cash-bank",
    icon: Landmark,
  },
  {
    title: "Pihak Terkait",
    description:
      "Kelola data pelanggan, pemasok, karyawan, dan pihak lain yang terhubung dengan transaksi.",
    href: "/master-data/parties",
    icon: Users,
  },
  {
    title: "Metode Pembayaran",
    description:
      "Definisikan cara pembayaran (tunai, transfer, kartu, e-wallet) tanpa menyimpan kredensial sensitif.",
    href: "/master-data/payment-methods",
    icon: CreditCard,
  },
];

export default function MasterDataIndexPage() {
  return (
    <MasterDataPageShell
      title="Master Data"
      description="Fondasi data referensi akuntansi dan operasional per workspace."
      breadcrumbLabel="Ringkasan"
    >
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {MASTER_DATA_MODULES.map((module) => {
          const Icon = module.icon;
          return (
            <Card key={module.href} className="flex flex-col justify-between">
              <CardHeader>
                <div className="mb-2 flex h-9 w-9 items-center justify-center rounded-lg bg-primary/10 text-primary">
                  <Icon className="h-4 w-4" />
                </div>
                <CardTitle className="text-base">{module.title}</CardTitle>
                <CardDescription className="text-xs leading-relaxed">
                  {module.description}
                </CardDescription>
              </CardHeader>
              <CardContent>
                <Button asChild variant="outline" size="sm" className="w-full">
                  <Link href={module.href}>
                    <span>Buka {module.title}</span>
                    <ArrowRight className="h-3.5 w-3.5" />
                  </Link>
                </Button>
              </CardContent>
            </Card>
          );
        })}
      </div>
    </MasterDataPageShell>
  );
}
