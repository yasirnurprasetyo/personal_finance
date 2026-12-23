"use client";

import * as React from "react";
import { Plus, Trash2 } from "lucide-react";
import { CurrencyInput } from "@/components/patterns/currency-input";
import { AccountSelect } from "@/components/transactions/account-select";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { formatIdr, parseDecimalToCents } from "@/lib/format";
import {
  calculateJournalBalance,
  type JournalDraftLineInput,
} from "@/lib/transactions";
import type { Account } from "@/types/master-data";

interface JournalLinesEditorProps {
  lines: JournalDraftLineInput[];
  onChange: (nextLines: JournalDraftLineInput[]) => void;
  accounts: Account[];
  lineErrors?: Record<number, string>;
  disabled?: boolean;
}

export function JournalLinesEditor({
  lines,
  onChange,
  accounts,
  lineErrors = {},
  disabled = false,
}: JournalLinesEditorProps) {
  const summary = React.useMemo(() => calculateJournalBalance(lines), [lines]);

  const updateLine = (
    index: number,
    patch: Partial<JournalDraftLineInput>,
  ) => {
    const next = lines.map((line, i) =>
      i === index ? { ...line, ...patch } : line,
    );
    onChange(next);
  };

  const handleDebitChange = (index: number, nextDebit: string) => {
    const debitCents = parseDecimalToCents(nextDebit);
    if (debitCents !== null && debitCents > BigInt(0)) {
      updateLine(index, { debit: nextDebit, credit: "0" });
    } else {
      updateLine(index, { debit: nextDebit });
    }
  };

  const handleCreditChange = (index: number, nextCredit: string) => {
    const creditCents = parseDecimalToCents(nextCredit);
    if (creditCents !== null && creditCents > BigInt(0)) {
      updateLine(index, { credit: nextCredit, debit: "0" });
    } else {
      updateLine(index, { credit: nextCredit });
    }
  };

  const handleAddLine = () => {
    onChange([
      ...lines,
      { account_id: "", description: "", debit: "0", credit: "0" },
    ]);
  };

  const handleRemoveLine = (index: number) => {
    if (lines.length <= 2) {
      return;
    }
    onChange(lines.filter((_, i) => i !== index));
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 className="text-sm font-semibold text-foreground">
            Baris Jurnal Double-Entry
          </h3>
          <p className="text-xs text-muted-foreground">
            Minimal 2 baris akun aktif. Setiap baris hanya mengisi Debit atau
            Kredit.
          </p>
        </div>
        <Button
          type="button"
          variant="outline"
          size="sm"
          disabled={disabled}
          onClick={handleAddLine}
        >
          <Plus className="h-4 w-4" />
          <span>Tambah Baris</span>
        </Button>
      </div>

      <div className="rounded-lg border border-border">
        <Table>
          <TableHeader>
            <TableRow className="hover:bg-transparent">
              <TableHead className="w-[44px]">#</TableHead>
              <TableHead className="min-w-[230px]">Akun COA</TableHead>
              <TableHead className="min-w-[170px]">Keterangan Baris</TableHead>
              <TableHead className="min-w-[155px] text-right">Debit</TableHead>
              <TableHead className="min-w-[155px] text-right">Kredit</TableHead>
              <TableHead className="w-[56px] text-right">Hapus</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {lines.map((line, index) => (
              <React.Fragment key={index}>
                <TableRow>
                  <TableCell className="text-xs text-muted-foreground tabular-nums-finance">
                    {index + 1}
                  </TableCell>
                  <TableCell>
                    <AccountSelect
                      id={`journal-line-account-${index}`}
                      value={line.account_id}
                      onValueChange={(nextAccountId) =>
                        updateLine(index, { account_id: nextAccountId })
                      }
                      accounts={accounts}
                      disabled={disabled}
                      invalid={Boolean(lineErrors[index])}
                    />
                  </TableCell>
                  <TableCell>
                    <Input
                      type="text"
                      placeholder="Keterangan baris (opsional)"
                      value={line.description}
                      onChange={(e) =>
                        updateLine(index, { description: e.target.value })
                      }
                      disabled={disabled}
                    />
                  </TableCell>
                  <TableCell>
                    <CurrencyInput
                      aria-label={`Debit baris ${index + 1}`}
                      value={line.debit}
                      onValueChange={(val) => handleDebitChange(index, val)}
                      disabled={disabled}
                      invalid={Boolean(lineErrors[index])}
                    />
                  </TableCell>
                  <TableCell>
                    <CurrencyInput
                      aria-label={`Kredit baris ${index + 1}`}
                      value={line.credit}
                      onValueChange={(val) => handleCreditChange(index, val)}
                      disabled={disabled}
                      invalid={Boolean(lineErrors[index])}
                    />
                  </TableCell>
                  <TableCell className="text-right">
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      disabled={disabled || lines.length <= 2}
                      aria-label={`Hapus baris ${index + 1}`}
                      onClick={() => handleRemoveLine(index)}
                      className="text-destructive hover:text-destructive"
                    >
                      <Trash2 className="h-4 w-4" />
                    </Button>
                  </TableCell>
                </TableRow>
                {lineErrors[index] ? (
                  <TableRow className="hover:bg-transparent">
                    <TableCell colSpan={6} className="py-1.5">
                      <p
                        role="alert"
                        className="text-xs font-medium text-destructive"
                      >
                        Baris {index + 1}: {lineErrors[index]}
                      </p>
                    </TableCell>
                  </TableRow>
                ) : null}
              </React.Fragment>
            ))}
          </TableBody>
        </Table>
      </div>

      <div className="flex flex-col gap-3 rounded-lg border border-border bg-muted/30 p-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-center gap-2">
          <span className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
            Status Keseimbangan:
          </span>
          <Badge variant={summary.isBalanced ? "success" : "destructive"}>
            {summary.isBalanced ? "Seimbang" : "Belum Seimbang"}
          </Badge>
        </div>

        <div className="grid grid-cols-3 gap-4 text-right text-sm">
          <div>
            <p className="text-xs text-muted-foreground">Total Debit</p>
            <p className="font-mono font-semibold text-foreground tabular-nums-finance">
              {formatIdr(summary.totalDebit)}
            </p>
          </div>
          <div>
            <p className="text-xs text-muted-foreground">Total Kredit</p>
            <p className="font-mono font-semibold text-foreground tabular-nums-finance">
              {formatIdr(summary.totalCredit)}
            </p>
          </div>
          <div>
            <p className="text-xs text-muted-foreground">Selisih</p>
            <p
              className={`font-mono font-semibold tabular-nums-finance ${
                summary.isBalanced ? "text-success" : "text-destructive"
              }`}
            >
              {formatIdr(summary.difference)}
            </p>
          </div>
        </div>
      </div>
    </div>
  );
}
