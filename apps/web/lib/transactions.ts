import {
  compareDecimalStrings,
  diffDecimalStrings,
  parseDecimalToCents,
  sumDecimalStrings,
} from "./format";
import type {
  JournalStatus,
  TransactionStatus,
  TransactionType,
} from "../types/transaction";

export const TRANSACTION_TYPE_LABELS: Record<TransactionType, string> = {
  INCOME: "Pemasukan",
  EXPENSE: "Pengeluaran",
  TRANSFER: "Transfer",
};

export const TRANSACTION_STATUS_LABELS: Record<TransactionStatus, string> = {
  DRAFT: "Draft",
  POSTED: "Posted",
};

export const JOURNAL_STATUS_LABELS: Record<JournalStatus, string> = {
  DRAFT: "Draft",
  POSTED: "Posted",
};

export interface IncomeExpenseFormValues {
  transaction_date: string;
  amount: string;
  category_id: string;
  cash_bank_account_id: string;
  payment_method_id: string;
  related_party_id?: string;
  description?: string;
  reference_number?: string;
}

export interface IncomeExpenseValidationErrors {
  transaction_date?: string;
  amount?: string;
  category_id?: string;
  cash_bank_account_id?: string;
  payment_method_id?: string;
  related_party_id?: string;
  description?: string;
  reference_number?: string;
}

export function validateIncomeExpenseForm(
  values: IncomeExpenseFormValues,
  type: "INCOME" | "EXPENSE",
): IncomeExpenseValidationErrors {
  const errors: IncomeExpenseValidationErrors = {};

  if (!/^\d{4}-\d{2}-\d{2}$/.test(values.transaction_date.trim())) {
    errors.transaction_date = "Tanggal transaksi wajib dipilih.";
  }

  const cents = parseDecimalToCents(values.amount);
  if (cents === null || cents <= BigInt(0)) {
    errors.amount = "Jumlah transaksi harus lebih besar dari Rp 0.";
  }

  if (!values.category_id.trim()) {
    errors.category_id =
      type === "INCOME"
        ? "Kategori pemasukan wajib dipilih."
        : "Kategori pengeluaran wajib dipilih.";
  }

  if (!values.cash_bank_account_id.trim()) {
    errors.cash_bank_account_id =
      type === "INCOME"
        ? "Akun tujuan Kas/Bank wajib dipilih."
        : "Akun sumber Kas/Bank wajib dipilih.";
  }

  if (!values.payment_method_id.trim()) {
    errors.payment_method_id = "Metode pembayaran wajib dipilih.";
  }

  return errors;
}

export interface TransferFormValues {
  transaction_date: string;
  amount: string;
  source_account_id: string;
  destination_account_id: string;
  description?: string;
  reference_number?: string;
}

export interface TransferValidationErrors {
  transaction_date?: string;
  amount?: string;
  source_account_id?: string;
  destination_account_id?: string;
  description?: string;
  reference_number?: string;
}

export function validateTransferForm(
  values: TransferFormValues,
): TransferValidationErrors {
  const errors: TransferValidationErrors = {};

  if (!/^\d{4}-\d{2}-\d{2}$/.test(values.transaction_date.trim())) {
    errors.transaction_date = "Tanggal transfer wajib dipilih.";
  }

  const cents = parseDecimalToCents(values.amount);
  if (cents === null || cents <= BigInt(0)) {
    errors.amount = "Jumlah transfer harus lebih besar dari Rp 0.";
  }

  if (!values.source_account_id.trim()) {
    errors.source_account_id = "Akun asal wajib dipilih.";
  }

  if (!values.destination_account_id.trim()) {
    errors.destination_account_id = "Akun tujuan wajib dipilih.";
  } else if (
    values.source_account_id.trim() !== "" &&
    values.source_account_id.trim() === values.destination_account_id.trim()
  ) {
    errors.destination_account_id =
      "Akun asal dan akun tujuan transfer harus berbeda.";
  }

  return errors;
}

export interface JournalDraftLineInput {
  account_id: string;
  description: string;
  debit: string;
  credit: string;
}

export interface JournalFormValues {
  journal_date: string;
  description: string;
  reference_number?: string;
  lines: JournalDraftLineInput[];
  activeAccountIds?: Set<string>;
}

export interface JournalBalanceSummary {
  totalDebit: string;
  totalCredit: string;
  difference: string;
  isBalanced: boolean;
  hasPositiveTotal: boolean;
}

export function calculateJournalBalance(
  lines: JournalDraftLineInput[],
): JournalBalanceSummary {
  const totalDebit = sumDecimalStrings(lines.map((line) => line.debit));
  const totalCredit = sumDecimalStrings(lines.map((line) => line.credit));
  const difference = diffDecimalStrings(totalDebit, totalCredit);
  const hasPositiveTotal = compareDecimalStrings(totalDebit, "0.00") > 0;
  const isBalanced =
    compareDecimalStrings(totalDebit, totalCredit) === 0 && hasPositiveTotal;

  return {
    totalDebit,
    totalCredit,
    difference,
    isBalanced,
    hasPositiveTotal,
  };
}

export interface JournalValidationResult {
  headerErrors: {
    journal_date?: string;
    description?: string;
    lines?: string;
  };
  lineErrors: Record<number, string>;
  hasErrors: boolean;
}

export function validateJournalForm(
  values: JournalFormValues,
  requireBalancedForPosting: boolean,
): JournalValidationResult {
  const headerErrors: JournalValidationResult["headerErrors"] = {};
  const lineErrors: Record<number, string> = {};

  if (!/^\d{4}-\d{2}-\d{2}$/.test(values.journal_date.trim())) {
    headerErrors.journal_date = "Tanggal jurnal wajib dipilih.";
  }

  if (!values.description.trim()) {
    headerErrors.description = "Keterangan jurnal wajib diisi.";
  }

  if (values.lines.length < 2) {
    headerErrors.lines = "Jurnal minimal harus memiliki 2 baris akun.";
  }

  let hasDebitLine = false;
  let hasCreditLine = false;

  values.lines.forEach((line, index) => {
    if (!line.account_id.trim()) {
      lineErrors[index] = "Akun COA wajib dipilih.";
      return;
    }

    if (
      values.activeAccountIds &&
      !values.activeAccountIds.has(line.account_id.trim())
    ) {
      lineErrors[index] = "Akun COA harus berstatus aktif.";
      return;
    }

    const debitCents = parseDecimalToCents(line.debit);
    const creditCents = parseDecimalToCents(line.credit);

    if (debitCents === null || creditCents === null) {
      lineErrors[index] =
        "Nominal debit/kredit harus berupa angka non-negatif valid.";
      return;
    }

    const zero = BigInt(0);

    if (debitCents > zero && creditCents > zero) {
      lineErrors[index] =
        "Satu baris hanya boleh mengisi Debit atau Kredit, tidak keduanya.";
      return;
    }

    if (debitCents === zero && creditCents === zero) {
      lineErrors[index] =
        "Nominal Debit atau Kredit pada baris harus lebih dari 0.";
      return;
    }

    if (debitCents > zero) {
      hasDebitLine = true;
    }
    if (creditCents > zero) {
      hasCreditLine = true;
    }
  });

  if (requireBalancedForPosting && !headerErrors.lines) {
    const summary = calculateJournalBalance(values.lines);
    if (!hasDebitLine || !hasCreditLine) {
      headerErrors.lines =
        "Jurnal harus memiliki minimal satu baris Debit dan satu baris Kredit sebelum diposting.";
    } else if (!summary.isBalanced) {
      headerErrors.lines =
        "Total Debit dan Total Kredit harus seimbang sebelum jurnal diposting.";
    }
  }

  const hasErrors =
    Object.keys(headerErrors).length > 0 || Object.keys(lineErrors).length > 0;

  return {
    headerErrors,
    lineErrors,
    hasErrors,
  };
}
