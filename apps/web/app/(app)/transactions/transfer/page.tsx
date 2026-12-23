"use client";

import * as React from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Eye, List } from "lucide-react";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { TransactionPageShell } from "@/components/transactions/transaction-page-shell";
import { TransferTransactionForm } from "@/components/transactions/transfer-form";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { canActorManageTransactions } from "@/lib/roles";

export default function TransferTransactionPage() {
  const router = useRouter();
  const { currentWorkspace } = useWorkspace();
  const canManage = canActorManageTransactions(
    currentWorkspace?.current_user_role,
  );

  return (
    <TransactionPageShell
      title="Transfer"
      description="Catat pemindahan saldo antar akun Kas dan Bank di dalam workspace yang sama."
      breadcrumbLabel="Transfer"
      actions={
        <Button variant="outline" size="sm" asChild>
          <Link href="/transactions?type=TRANSFER">
            <List className="h-4 w-4" />
            <span>Daftar Transfer</span>
          </Link>
        </Button>
      }
    >
      {currentWorkspace ? (
        canManage ? (
          <TransferTransactionForm
            workspaceId={currentWorkspace.id}
            onSaved={(saved) => router.push(`/transactions/${saved.id}`)}
            onCancel={() => router.push("/transactions?type=TRANSFER")}
          />
        ) : (
          <Alert>
            <Eye className="h-4 w-4" />
            <AlertTitle>Akses Baca-Saja</AlertTitle>
            <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <span>
                Peran Anda pada workspace ini adalah Viewer sehingga tidak
                dapat mencatat transfer antar akun baru.
              </span>
              <Button variant="outline" size="sm" asChild>
                <Link href="/transactions?type=TRANSFER">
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
