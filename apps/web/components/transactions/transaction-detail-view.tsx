"use client";

import * as React from "react";
import Link from "next/link";
import {
  AlertTriangle,
  ArrowLeft,
  BookOpen,
  CheckCircle2,
  Pencil,
  Trash2,
} from "lucide-react";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import { IncomeExpenseTransactionForm } from "@/components/transactions/income-expense-form";
import { PostingConfirmationDialog } from "@/components/transactions/posting-confirmation-dialog";
import { TransactionStatusBadge } from "@/components/transactions/transaction-status-badge";
import { TransferTransactionForm } from "@/components/transactions/transfer-form";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import {
  deleteTransactionRequest,
  generateIdempotencyKey,
  postTransactionRequest,
} from "@/lib/api-client";
import { formatDateId, formatIdr } from "@/lib/format";
import { canActorManageTransactions } from "@/lib/roles";
import { TRANSACTION_TYPE_LABELS } from "@/lib/transactions";
import type { FinancialTransaction } from "@/types/transaction";
import type { WorkspaceRole } from "@/types/workspace";

interface TransactionDetailViewProps {
  workspaceId: string;
  actorRole: WorkspaceRole | null | undefined;
  transaction: FinancialTransaction;
  onRefresh: () => Promise<void>;
  onDeleted: () => void;
}

export function TransactionDetailView({
  workspaceId,
  actorRole,
  transaction,
  onRefresh,
  onDeleted,
}: TransactionDetailViewProps) {
  const canManage = canActorManageTransactions(actorRole);
  const isDraft = transaction.status === "DRAFT";

  const [isEditing, setIsEditing] = React.useState(false);
  const [confirmDeleteOpen, setConfirmDeleteOpen] = React.useState(false);
  const [confirmPostOpen, setConfirmPostOpen] = React.useState(false);
  const [postIdempotencyKey, setPostIdempotencyKey] = React.useState("");

  React.useEffect(() => {
    setIsEditing(false);
  }, [transaction.id, transaction.status]);

  if (isEditing && isDraft && canManage) {
    if (transaction.transaction_type === "TRANSFER") {
      return (
        <TransferTransactionForm
          workspaceId={workspaceId}
          initialTransaction={transaction}
          onSaved={async () => {
            setIsEditing(false);
            await onRefresh();
          }}
          onCancel={() => setIsEditing(false)}
        />
      );
    }

    return (
      <IncomeExpenseTransactionForm
        workspaceId={workspaceId}
        type={transaction.transaction_type}
        initialTransaction={transaction}
        onSaved={async () => {
          setIsEditing(false);
          await onRefresh();
        }}
        onCancel={() => setIsEditing(false)}
      />
    );
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Button asChild variant="outline" size="sm">
          <Link href="/transactions">
            <ArrowLeft className="h-4 w-4" />
            <span>Kembali ke Daftar Transaksi</span>
          </Link>
        </Button>

        <div className="flex flex-wrap items-center gap-2">
          {transaction.journal_entry_id ? (
            <Button asChild variant="outline" size="sm">
              <Link href={`/journals?detail=${transaction.journal_entry_id}`}>
                <BookOpen className="h-4 w-4" />
                <span>Lihat Jurnal</span>
              </Link>
            </Button>
          ) : null}

          {canManage && isDraft ? (
            <>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => setIsEditing(true)}
              >
                <Pencil className="h-4 w-4" />
                <span>Ubah Draft</span>
              </Button>
              <Button
                type="button"
                variant="destructive"
                size="sm"
                onClick={() => setConfirmDeleteOpen(true)}
              >
                <Trash2 className="h-4 w-4" />
                <span>Hapus Draft</span>
              </Button>
              <Button
                type="button"
                size="sm"
                onClick={() => {
                  setPostIdempotencyKey(generateIdempotencyKey());
                  setConfirmPostOpen(true);
                }}
              >
                <CheckCircle2 className="h-4 w-4" />
                <span>Posting Draft</span>
              </Button>
            </>
          ) : null}
        </div>
      </div>

      {transaction.journal_entry?.is_reversed ? (
        <Alert variant="warning">
          <AlertTriangle className="h-4 w-4" />
          <AlertTitle>Jurnal Terkait Telah Dibalikkan</AlertTitle>
          <AlertDescription>
            Jurnal akuntansi{" "}
            <span className="font-mono font-semibold">
              {transaction.journal_entry.journal_number ??
                transaction.journal_entry.id}
            </span>{" "}
            memiliki status turunan{" "}
            <span className="font-semibold">DIBALIKKAN</span> melalui jurnal
            pembalik. Transaksi asal tetap dipertahankan sebagai catatan
            historis yang tidak dapat diubah.
          </AlertDescription>
        </Alert>
      ) : null}

      <Card>
        <CardHeader>
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="space-y-1">
              <div className="flex flex-wrap items-center gap-2">
                <CardTitle className="font-mono text-lg">
                  {transaction.transaction_number ?? transaction.id}
                </CardTitle>
                <Badge variant="outline">
                  {TRANSACTION_TYPE_LABELS[transaction.transaction_type]}
                </Badge>
                <TransactionStatusBadge
                  status={transaction.status}
                  isReversed={Boolean(transaction.journal_entry?.is_reversed)}
                />
              </div>
              <CardDescription>
                Tanggal Transaksi: {formatDateId(transaction.transaction_date)}
              </CardDescription>
            </div>
            <div className="text-left sm:text-right">
              <p className="text-xs text-muted-foreground">Jumlah Transaksi</p>
              <p className="font-mono text-2xl font-bold text-foreground tabular-nums-finance">
                {formatIdr(transaction.amount)}
              </p>
            </div>
          </div>
        </CardHeader>

        <CardContent className="space-y-6">
          <dl className="grid grid-cols-1 gap-4 rounded-lg border border-border bg-muted/20 p-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div>
              <dt className="text-xs text-muted-foreground">Nomor Transaksi</dt>
              <dd className="font-mono font-semibold text-foreground">
                {transaction.transaction_number ?? "-"}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Jenis Transaksi</dt>
              <dd className="font-medium text-foreground">
                {TRANSACTION_TYPE_LABELS[transaction.transaction_type]}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">
                Tanggal Transaksi
              </dt>
              <dd className="font-medium text-foreground tabular-nums-finance">
                {formatDateId(transaction.transaction_date)}
              </dd>
            </div>

            {transaction.transaction_type !== "TRANSFER" ? (
              <>
                <div>
                  <dt className="text-xs text-muted-foreground">Kategori</dt>
                  <dd className="font-medium text-foreground">
                    {transaction.category?.name ?? "-"}
                  </dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">
                    {transaction.transaction_type === "INCOME"
                      ? "Masuk ke Kas/Bank"
                      : "Sumber Kas/Bank"}
                  </dt>
                  <dd className="font-medium text-foreground">
                    {transaction.cash_bank_account
                      ? `${transaction.cash_bank_account.name}${
                          transaction.cash_bank_account.account_number
                            ? ` (${transaction.cash_bank_account.account_number})`
                            : ""
                        }`
                      : "-"}
                  </dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">
                    Metode Pembayaran
                  </dt>
                  <dd className="font-medium text-foreground">
                    {transaction.payment_method?.name ?? "-"}
                  </dd>
                </div>
              </>
            ) : (
              <>
                <div>
                  <dt className="text-xs text-muted-foreground">Dari Akun</dt>
                  <dd className="font-medium text-foreground">
                    {transaction.source_account
                      ? `${transaction.source_account.name}${
                          transaction.source_account.account_number
                            ? ` (${transaction.source_account.account_number})`
                            : ""
                        }`
                      : "-"}
                  </dd>
                </div>
                <div>
                  <dt className="text-xs text-muted-foreground">Ke Akun</dt>
                  <dd className="font-medium text-foreground">
                    {transaction.destination_account
                      ? `${transaction.destination_account.name}${
                          transaction.destination_account.account_number
                            ? ` (${transaction.destination_account.account_number})`
                            : ""
                        }`
                      : "-"}
                  </dd>
                </div>
              </>
            )}

            {transaction.related_party ? (
              <div>
                <dt className="text-xs text-muted-foreground">Pihak Terkait</dt>
                <dd className="font-medium text-foreground">
                  {transaction.related_party.name}
                </dd>
              </div>
            ) : null}

            <div>
              <dt className="text-xs text-muted-foreground">Nomor Referensi</dt>
              <dd className="font-medium text-foreground">
                {transaction.reference_number ?? "-"}
              </dd>
            </div>

            <div>
              <dt className="text-xs text-muted-foreground">Status</dt>
              <dd className="mt-0.5">
                <TransactionStatusBadge
                  status={transaction.status}
                  isReversed={Boolean(transaction.journal_entry?.is_reversed)}
                />
              </dd>
            </div>

            <div>
              <dt className="text-xs text-muted-foreground">Dibuat Oleh</dt>
              <dd className="font-medium text-foreground">
                {transaction.creator?.name ?? transaction.created_by}
              </dd>
            </div>

            <div>
              <dt className="text-xs text-muted-foreground">Diposting Oleh</dt>
              <dd className="font-medium text-foreground">
                {transaction.poster?.name ?? "-"}
              </dd>
            </div>

            <div>
              <dt className="text-xs text-muted-foreground">Tanggal Posting</dt>
              <dd className="font-medium text-foreground tabular-nums-finance">
                {transaction.posted_at ? formatDateId(transaction.posted_at) : "-"}
              </dd>
            </div>

            <div>
              <dt className="text-xs text-muted-foreground">Referensi Jurnal</dt>
              <dd className="font-mono font-medium text-foreground">
                {transaction.journal_entry ? (
                  <Link
                    href={`/journals?detail=${transaction.journal_entry.id}`}
                    className="text-primary underline-offset-4 hover:underline"
                  >
                    {transaction.journal_entry.journal_number ??
                      transaction.journal_entry.id}
                  </Link>
                ) : (
                  "-"
                )}
              </dd>
            </div>
          </dl>

          <div>
            <p className="text-xs text-muted-foreground">Keterangan</p>
            <p className="mt-1 text-sm text-foreground">
              {transaction.description ?? "Tidak ada keterangan."}
            </p>
          </div>
        </CardContent>
      </Card>

      <ConfirmDeleteDialog
        open={confirmDeleteOpen}
        onOpenChange={setConfirmDeleteOpen}
        title="Hapus Draft Transaksi"
        description={`Apakah Anda yakin ingin menghapus draft transaksi "${
          transaction.transaction_number ?? transaction.id
        }"?`}
        warningText="Draft transaksi yang dihapus tidak dapat dipulihkan."
        onConfirm={async () => {
          const res = await deleteTransactionRequest(
            workspaceId,
            transaction.id,
          );
          onDeleted();
          return res.message;
        }}
      />

      <PostingConfirmationDialog
        open={confirmPostOpen}
        onOpenChange={setConfirmPostOpen}
        title="Konfirmasi Posting Transaksi"
        description="Transaksi akan diposting dan membentuk jurnal double-entry permanen."
        summaryItems={[
          {
            label: "Nomor Transaksi",
            value: transaction.transaction_number ?? "-",
          },
          { label: "Tanggal", value: formatDateId(transaction.transaction_date) },
          {
            label: "Jenis",
            value: TRANSACTION_TYPE_LABELS[transaction.transaction_type],
          },
          { label: "Jumlah", value: formatIdr(transaction.amount) },
        ]}
        onConfirm={async () => {
          const res = await postTransactionRequest(
            workspaceId,
            transaction.id,
            postIdempotencyKey,
          );
          await onRefresh();
          return res.message;
        }}
      />
    </div>
  );
}
