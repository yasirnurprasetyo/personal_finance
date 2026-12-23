"use client";

import * as React from "react";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { AlertCircle, ArrowLeft, RefreshCw } from "lucide-react";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { TransactionDetailView } from "@/components/transactions/transaction-detail-view";
import { TransactionPageShell } from "@/components/transactions/transaction-page-shell";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useWorkspaceQuery } from "@/hooks/use-workspace-resource";
import { getTransactionRequest } from "@/lib/api-client";

export default function TransactionDetailPage() {
  const params = useParams<{ id: string }>();
  const router = useRouter();
  const transactionId = typeof params?.id === "string" ? params.id : "";
  const { currentWorkspace } = useWorkspace();

  const { data, isLoading, error, refetch } = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id && transactionId),
    defaultErrorMessage: "Gagal memuat detail transaksi.",
    fetcher: (workspaceId, signal) =>
      getTransactionRequest(workspaceId, transactionId, signal),
  });

  const transaction = data?.transaction ?? null;
  const pageTitle = transaction?.transaction_number
    ? `Transaksi ${transaction.transaction_number}`
    : "Detail Transaksi";

  return (
    <TransactionPageShell
      title={pageTitle}
      description="Lihat rincian transaksi keuangan, status posting, serta jurnal akuntansi yang tertaut."
      breadcrumbLabel="Detail Transaksi"
      actions={
        <Button variant="outline" size="sm" asChild>
          <Link href="/transactions">
            <ArrowLeft className="h-4 w-4" />
            <span>Daftar Transaksi</span>
          </Link>
        </Button>
      }
    >
      {currentWorkspace ? (
        isLoading ? (
          <Card>
            <CardHeader className="space-y-2">
              <Skeleton className="h-6 w-48" />
              <Skeleton className="h-4 w-72" />
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <Skeleton className="h-14 w-full" />
                <Skeleton className="h-14 w-full" />
                <Skeleton className="h-14 w-full" />
              </div>
              <Skeleton className="h-24 w-full" />
            </CardContent>
          </Card>
        ) : error ? (
          <Alert variant="destructive">
            <AlertCircle className="h-4 w-4" />
            <AlertTitle>Transaksi tidak dapat dimuat</AlertTitle>
            <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <span>{error}</span>
              <div className="flex flex-wrap items-center gap-2">
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => void refetch()}
                >
                  <RefreshCw className="h-4 w-4" />
                  <span>Coba Lagi</span>
                </Button>
                <Button size="sm" variant="outline" asChild>
                  <Link href="/transactions">Kembali ke Daftar</Link>
                </Button>
              </div>
            </AlertDescription>
          </Alert>
        ) : transaction ? (
          <TransactionDetailView
            workspaceId={currentWorkspace.id}
            actorRole={currentWorkspace.current_user_role}
            transaction={transaction}
            onRefresh={async () => {
              await refetch();
            }}
            onDeleted={() => {
              router.push(
                `/transactions?type=${transaction.transaction_type}`,
              );
            }}
          />
        ) : null
      ) : null}
    </TransactionPageShell>
  );
}
