"use client";

import * as React from "react";
import Link from "next/link";
import { useParams, useRouter, useSearchParams } from "next/navigation";
import { AlertCircle, ArrowLeft, RefreshCw } from "lucide-react";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { GeneralJournalDetailView } from "@/components/transactions/general-journal-detail-view";
import { TransactionDetailView } from "@/components/transactions/transaction-detail-view";
import { TransactionPageShell } from "@/components/transactions/transaction-page-shell";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useWorkspaceQuery } from "@/hooks/use-workspace-resource";
import { getJournalRequest, getTransactionRequest } from "@/lib/api-client";

export default function TransactionDetailPage() {
  const params = useParams<{ id: string }>();
  const searchParams = useSearchParams();
  const router = useRouter();

  const transactionId = typeof params?.id === "string" ? params.id : "";
  const isJournalSource = searchParams.get("source") === "journal";
  const initialEditMode = searchParams.get("edit") === "1";

  const { currentWorkspace } = useWorkspace();

  const transactionQuery = useWorkspaceQuery({
    enabled: Boolean(
      currentWorkspace?.id && transactionId && !isJournalSource,
    ),
    defaultErrorMessage: "Gagal memuat detail transaksi.",
    fetcher: (workspaceId, signal) =>
      getTransactionRequest(workspaceId, transactionId, signal),
  });

  const journalQuery = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id && transactionId && isJournalSource),
    defaultErrorMessage: "Gagal memuat detail jurnal umum.",
    fetcher: (workspaceId, signal) =>
      getJournalRequest(workspaceId, transactionId, signal),
  });

  const transaction = transactionQuery.data?.transaction ?? null;
  const journal = journalQuery.data?.journal ?? null;
  const isLoading = isJournalSource
    ? journalQuery.isLoading
    : transactionQuery.isLoading;
  const error = isJournalSource ? journalQuery.error : transactionQuery.error;
  const refetch = isJournalSource
    ? journalQuery.refetch
    : transactionQuery.refetch;

  const pageTitle = isJournalSource
    ? journal?.journal_number
      ? `Jurnal ${journal.journal_number}`
      : "Detail Jurnal Umum"
    : transaction?.transaction_number
      ? `Transaksi ${transaction.transaction_number}`
      : "Detail Transaksi";

  return (
    <TransactionPageShell
      title={pageTitle}
      description="Lihat rincian transaksi keuangan, status posting, baris jurnal akuntansi, serta informasi pembalikan."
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
        ) : isJournalSource && journal ? (
          <GeneralJournalDetailView
            workspaceId={currentWorkspace.id}
            actorRole={currentWorkspace.current_user_role}
            journal={journal}
            onRefresh={async () => {
              await journalQuery.refetch();
            }}
            onDeleted={() => {
              router.push("/transactions?type=GENERAL_JOURNAL");
            }}
          />
        ) : transaction ? (
          <TransactionDetailView
            workspaceId={currentWorkspace.id}
            actorRole={currentWorkspace.current_user_role}
            transaction={transaction}
            initialEditMode={initialEditMode}
            onRefresh={async () => {
              await transactionQuery.refetch();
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
