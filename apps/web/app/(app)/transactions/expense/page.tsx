"use client";

import * as React from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Eye, List } from "lucide-react";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { IncomeExpenseTransactionForm } from "@/components/transactions/income-expense-form";
import { TransactionPageShell } from "@/components/transactions/transaction-page-shell";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { canActorManageTransactions } from "@/lib/roles";

export default function ExpenseTransactionPage() {
  const router = useRouter();
  const { currentWorkspace } = useWorkspace();
  const canManage = canActorManageTransactions(
    currentWorkspace?.current_user_role,
  );

  return (
    <TransactionPageShell
      title="Pengeluaran"
      description="Catat transaksi pengeluaran dana dari akun Kas atau Bank workspace."
      breadcrumbLabel="Pengeluaran"
      actions={
        <Button variant="outline" size="sm" asChild>
          <Link href="/transactions?type=EXPENSE">
            <List className="h-4 w-4" />
            <span>Daftar Pengeluaran</span>
          </Link>
        </Button>
      }
    >
      {currentWorkspace ? (
        canManage ? (
          <IncomeExpenseTransactionForm
            workspaceId={currentWorkspace.id}
            type="EXPENSE"
            onSaved={(saved) => router.push(`/transactions/${saved.id}`)}
            onCancel={() => router.push("/transactions?type=EXPENSE")}
          />
        ) : (
          <Alert>
            <Eye className="h-4 w-4" />
            <AlertTitle>Akses Baca-Saja</AlertTitle>
            <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <span>
                Peran Anda pada workspace ini adalah Viewer sehingga tidak
                dapat mencatat transaksi pengeluaran baru.
              </span>
              <Button variant="outline" size="sm" asChild>
                <Link href="/transactions?type=EXPENSE">
                  Lihat Daftar Transaksi
                </Link>
              </Button>
            </AlertDescription>
          </Alert>
        )
      ) : null}
    </TransactionPageShell>
  );
}
