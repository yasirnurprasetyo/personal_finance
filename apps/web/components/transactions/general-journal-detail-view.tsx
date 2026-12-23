"use client";

import * as React from "react";
import Link from "next/link";
import {
  AlertTriangle,
  ArrowLeft,
  BookOpen,
  CheckCircle2,
  Pencil,
  RotateCcw,
  Trash2,
} from "lucide-react";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import { PostingConfirmationDialog } from "@/components/transactions/posting-confirmation-dialog";
import { TransactionStatusBadge } from "@/components/transactions/transaction-status-badge";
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
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import {
  deleteJournalRequest,
  generateIdempotencyKey,
  postJournalRequest,
} from "@/lib/api-client";
import { formatDateId, formatIdr } from "@/lib/format";
import { canActorManageTransactions } from "@/lib/roles";
import type { JournalEntry } from "@/types/transaction";
import type { WorkspaceRole } from "@/types/workspace";

interface GeneralJournalDetailViewProps {
  workspaceId: string;
  actorRole: WorkspaceRole | null | undefined;
  journal: JournalEntry;
  onRefresh: () => Promise<void>;
  onDeleted: () => void;
}

export function GeneralJournalDetailView({
  workspaceId,
  actorRole,
  journal,
  onRefresh,
  onDeleted,
}: GeneralJournalDetailViewProps) {
  const canManage = canActorManageTransactions(actorRole);
  const isDraft = journal.status === "DRAFT";
  const isReversed = journal.is_reversed;
  const reversalJournalId =
    journal.reversal_journal_id ?? journal.reversal_journal?.id ?? null;

  const [confirmDeleteOpen, setConfirmDeleteOpen] = React.useState(false);
  const [confirmPostOpen, setConfirmPostOpen] = React.useState(false);
  const [postIdempotencyKey, setPostIdempotencyKey] = React.useState("");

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
          <Button asChild variant="outline" size="sm">
            <Link href={`/journals?detail=${journal.id}`}>
              <BookOpen className="h-4 w-4" />
              <span>{isReversed ? "Lihat Jurnal Asal" : "Lihat Jurnal"}</span>
            </Link>
          </Button>

          {isReversed && reversalJournalId ? (
            <Button asChild variant="outline" size="sm">
              <Link href={`/journals?detail=${reversalJournalId}`}>
                <RotateCcw className="h-4 w-4" />
                <span>Lihat Jurnal Pembalik</span>
              </Link>
            </Button>
          ) : null}

          {canManage && isDraft ? (
            <>
              <Button asChild variant="outline" size="sm">
                <Link href={`/journals?edit=${journal.id}`}>
                  <Pencil className="h-4 w-4" />
                  <span>Ubah Draft</span>
                </Link>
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

      {isReversed ? (
        <Alert variant="warning">
          <AlertTriangle className="h-4 w-4" />
          <AlertTitle>Informasi Pembalikan Jurnal (DIBALIKKAN)</AlertTitle>
          <AlertDescription className="mt-2 space-y-3">
            <p>
              Jurnal umum ini telah dibalikkan melalui jurnal pembalik terpisah.
              Baris jurnal asal tetap dipertahankan tanpa perubahan.
            </p>
            <dl className="grid grid-cols-1 gap-3 rounded-md border border-border/60 bg-background/80 p-3 text-xs sm:grid-cols-2 lg:grid-cols-3">
              <div>
                <dt className="text-muted-foreground">Nomor Jurnal Asal</dt>
                <dd className="font-mono font-semibold text-foreground">
                  {journal.journal_number ?? journal.id}
                </dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Nomor Jurnal Pembalik</dt>
                <dd className="font-mono font-semibold text-foreground">
                  {journal.reversal_journal?.journal_number ? (
                    <Link
                      href={`/transactions/${journal.reversal_journal.id}?source=journal`}
                      className="text-primary underline-offset-4 hover:underline"
                    >
                      {journal.reversal_journal.journal_number}
                    </Link>
                  ) : (
                    reversalJournalId ?? "-"
                  )}
                </dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Tanggal Pembalikan</dt>
                <dd className="font-medium text-foreground">
                  {journal.reversal_journal?.journal_date
                    ? formatDateId(journal.reversal_journal.journal_date)
                    : journal.reversed_at
                      ? formatDateId(journal.reversed_at)
                      : "-"}
                </dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Dibalikkan Oleh</dt>
                <dd className="font-medium text-foreground">
                  {journal.reverser?.name ?? journal.reversed_by ?? "-"}
                </dd>
              </div>
              <div className="sm:col-span-2">
                <dt className="text-muted-foreground">Alasan Pembalikan</dt>
                <dd className="font-medium text-foreground">
                  {journal.reversal_reason ?? "-"}
                </dd>
              </div>
            </dl>
          </AlertDescription>
        </Alert>
      ) : null}

      {journal.is_reversal && journal.original_journal ? (
        <Alert>
          <BookOpen className="h-4 w-4" />
          <AlertTitle>Jurnal Pembalik</AlertTitle>
          <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
            <span>
              Jurnal ini membalik jurnal asal{" "}
              <span className="font-mono font-semibold">
                {journal.original_journal.journal_number ??
                  journal.original_journal.id}
              </span>{" "}
              ({formatDateId(journal.original_journal.journal_date)}).
            </span>
            <Button asChild variant="outline" size="sm">
              <Link
                href={`/transactions/${journal.original_journal.id}?source=journal`}
              >
                Lihat Jurnal Asal
              </Link>
            </Button>
          </AlertDescription>
        </Alert>
      ) : null}

      <Card>
        <CardHeader>
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="space-y-1">
              <div className="flex flex-wrap items-center gap-2">
                <CardTitle className="font-mono text-lg">
                  {journal.journal_number ?? journal.id}
                </CardTitle>
                <Badge variant="outline">Jurnal Umum</Badge>
                {journal.is_reversal ? (
                  <Badge variant="secondary">Pembalik</Badge>
                ) : null}
                <TransactionStatusBadge
                  status={journal.status}
                  isReversed={isReversed}
                />
              </div>
              <CardDescription>
                Tanggal Jurnal: {formatDateId(journal.journal_date)}
              </CardDescription>
            </div>
            <div className="text-left sm:text-right">
              <p className="text-xs text-muted-foreground">Total Jurnal</p>
              <p className="font-mono text-2xl font-bold text-foreground tabular-nums-finance">
                {formatIdr(journal.total_debit)}
              </p>
            </div>
          </div>
        </CardHeader>

        <CardContent className="space-y-6">
          <dl className="grid grid-cols-1 gap-4 rounded-lg border border-border bg-muted/20 p-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div>
              <dt className="text-xs text-muted-foreground">Nomor Jurnal</dt>
              <dd className="font-mono font-semibold text-foreground">
                {journal.journal_number ?? "-"}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Jenis Transaksi</dt>
              <dd className="font-medium text-foreground">Jurnal Umum</dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Tanggal Jurnal</dt>
              <dd className="font-medium text-foreground tabular-nums-finance">
                {formatDateId(journal.journal_date)}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Nomor Referensi</dt>
              <dd className="font-medium text-foreground">
                {journal.reference_number ?? "-"}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Status</dt>
              <dd className="mt-0.5">
                <TransactionStatusBadge
                  status={journal.status}
                  isReversed={isReversed}
                />
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Total Debit / Kredit</dt>
              <dd className="font-mono font-medium text-foreground tabular-nums-finance">
                {formatIdr(journal.total_debit)} / {formatIdr(journal.total_credit)}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Dibuat Oleh</dt>
              <dd className="font-medium text-foreground">
                {journal.creator?.name ?? journal.created_by}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Tanggal Dibuat</dt>
              <dd className="font-medium text-foreground tabular-nums-finance">
                {journal.created_at ? formatDateId(journal.created_at) : "-"}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-muted-foreground">Diposting Oleh</dt>
              <dd className="font-medium text-foreground">
                {journal.poster?.name ?? "-"}
                {journal.posted_at
                  ? ` (${formatDateId(journal.posted_at)})`
                  : ""}
              </dd>
            </div>
          </dl>

          <div>
            <p className="text-xs text-muted-foreground">Keterangan</p>
            <p className="mt-1 text-sm text-foreground">
              {journal.description}
            </p>
          </div>

          <div className="space-y-2">
            <p className="text-sm font-medium text-foreground">Baris Jurnal</p>
            <div className="overflow-x-auto rounded-lg border border-border">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Akun COA</TableHead>
                    <TableHead>Keterangan Baris</TableHead>
                    <TableHead className="text-right">Debit</TableHead>
                    <TableHead className="text-right">Kredit</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {(journal.lines ?? []).map((line) => (
                    <TableRow key={line.id}>
                      <TableCell className="text-sm font-medium">
                        {line.account
                          ? `${line.account.code} — ${line.account.name}`
                          : line.account_id}
                      </TableCell>
                      <TableCell className="text-sm text-muted-foreground">
                        {line.description ?? "-"}
                      </TableCell>
                      <TableCell className="whitespace-nowrap text-right font-mono tabular-nums-finance">
                        {formatIdr(line.debit)}
                      </TableCell>
                      <TableCell className="whitespace-nowrap text-right font-mono tabular-nums-finance">
                        {formatIdr(line.credit)}
                      </TableCell>
                    </TableRow>
                  ))}
                  <TableRow className="bg-muted/40 font-semibold">
                    <TableCell colSpan={2}>Total</TableCell>
                    <TableCell className="whitespace-nowrap text-right font-mono tabular-nums-finance">
                      {formatIdr(journal.total_debit)}
                    </TableCell>
                    <TableCell className="whitespace-nowrap text-right font-mono tabular-nums-finance">
                      {formatIdr(journal.total_credit)}
                    </TableCell>
                  </TableRow>
                </TableBody>
              </Table>
            </div>
          </div>
        </CardContent>
      </Card>

      <ConfirmDeleteDialog
        open={confirmDeleteOpen}
        onOpenChange={setConfirmDeleteOpen}
        title="Hapus Draft Jurnal Umum"
        description={`Apakah Anda yakin ingin menghapus draft jurnal "${journal.description}"?`}
        warningText="Draft jurnal yang dihapus tidak dapat dipulihkan."
        onConfirm={async () => {
          const res = await deleteJournalRequest(workspaceId, journal.id);
          onDeleted();
          return res.message;
        }}
      />

      <PostingConfirmationDialog
        open={confirmPostOpen}
        onOpenChange={setConfirmPostOpen}
        title="Konfirmasi Posting Jurnal"
        description="Setelah diposting, jurnal akan memperoleh nomor resmi dan bersifat permanen."
        summaryItems={[
          { label: "Tanggal", value: formatDateId(journal.journal_date) },
          { label: "Total Debit", value: formatIdr(journal.total_debit) },
          { label: "Total Kredit", value: formatIdr(journal.total_credit) },
        ]}
        onConfirm={async () => {
          const res = await postJournalRequest(
            workspaceId,
            journal.id,
            postIdempotencyKey,
          );
          await onRefresh();
          return `Jurnal ${res.journal.journal_number ?? ""} berhasil diposting.`;
        }}
      />
    </div>
  );
}
