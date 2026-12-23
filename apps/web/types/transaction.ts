import type {
  AccountSummary,
  CashBankAccountType,
  CategoryType,
  PaginationMeta,
  PartyType,
  PaymentMethodType,
} from "./master-data";

export type TransactionType = "INCOME" | "EXPENSE" | "TRANSFER";

export type UnifiedTransactionType = TransactionType | "GENERAL_JOURNAL";

export type TransactionStatus = "DRAFT" | "POSTED";

export type UnifiedTransactionStatusFilter = "DRAFT" | "POSTED" | "REVERSED";

export type JournalStatus = "DRAFT" | "POSTED";

export type RecordSource = "FINANCIAL_TRANSACTION" | "GENERAL_JOURNAL";

export interface TransactionCategorySummary {
  id: string;
  name: string;
  type: CategoryType;
  linked_coa_id: string | null;
}

export interface TransactionCashBankSummary {
  id: string;
  name: string;
  account_type: CashBankAccountType;
  institution_name: string | null;
  account_number: string | null;
  linked_coa_id: string;
}

export interface TransactionPaymentMethodSummary {
  id: string;
  name: string;
  method_type: PaymentMethodType;
}

export interface TransactionRelatedPartySummary {
  id: string;
  name: string;
  party_type: PartyType;
}

export interface TransactionUserSummary {
  id: string;
  name: string;
}

export interface TransactionJournalSummary {
  id: string;
  journal_number: string | null;
  journal_date: string;
  description?: string | null;
  reference_number?: string | null;
  status: JournalStatus;
  status_label?: string;
  derived_state: string | null;
  is_reversed: boolean;
  is_reversal?: boolean;
  total_debit: string;
  total_credit: string;
  posted_at: string | null;
  reversed_at?: string | null;
  reversed_by?: string | null;
  reverser?: TransactionUserSummary | null;
  reversal_of_id?: string | null;
  reversal_journal_id?: string | null;
  reversal_journal?: JournalReferenceSummary | null;
  reversal_reason?: string | null;
  lines?: JournalEntryLine[] | null;
}

export interface FinancialTransaction {
  id: string;
  workspace_id: string;
  transaction_number: string | null;
  transaction_type: TransactionType;
  transaction_type_label: string;
  transaction_date: string;
  amount: string;
  status: TransactionStatus;
  status_label: string;
  category_id: string | null;
  category?: TransactionCategorySummary | null;
  cash_bank_account_id: string | null;
  cash_bank_account?: TransactionCashBankSummary | null;
  source_account_id: string | null;
  source_account?: TransactionCashBankSummary | null;
  destination_account_id: string | null;
  destination_account?: TransactionCashBankSummary | null;
  payment_method_id: string | null;
  payment_method?: TransactionPaymentMethodSummary | null;
  related_party_id: string | null;
  related_party?: TransactionRelatedPartySummary | null;
  journal_entry_id: string | null;
  journal_entry?: TransactionJournalSummary | null;
  description: string | null;
  reference_number: string | null;
  created_by: string;
  creator?: TransactionUserSummary | null;
  posted_by: string | null;
  poster?: TransactionUserSummary | null;
  posted_at: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface ListTransactionsParams {
  search?: string;
  status?: TransactionStatus | "";
  date_from?: string;
  date_to?: string;
  sort_by?: "transaction_date" | "created_at" | "amount";
  sort_direction?: "asc" | "desc";
  page?: number;
  per_page?: number;
}

export interface IncomeExpenseTransactionPayload {
  transaction_date: string;
  amount: string;
  category_id: string;
  cash_bank_account_id: string;
  payment_method_id: string;
  related_party_id?: string | null;
  description?: string | null;
  reference_number?: string | null;
}

export interface TransferTransactionPayload {
  transaction_date: string;
  amount: string;
  source_account_id: string;
  destination_account_id: string;
  description?: string | null;
  reference_number?: string | null;
}

export interface UpdateTransactionPayload {
  transaction_date?: string;
  amount?: string;
  category_id?: string | null;
  cash_bank_account_id?: string | null;
  source_account_id?: string | null;
  destination_account_id?: string | null;
  payment_method_id?: string | null;
  related_party_id?: string | null;
  description?: string | null;
  reference_number?: string | null;
}

export interface TransactionListResponse {
  transactions: FinancialTransaction[];
  meta: PaginationMeta;
}

export interface UnifiedTransactionItem {
  id: string;
  workspace_id: string;
  record_source: RecordSource;
  transaction_number: string | null;
  transaction_type: UnifiedTransactionType;
  transaction_type_label: string;
  transaction_date: string;
  description: string | null;
  reference_number: string | null;
  amount: string;
  status: TransactionStatus;
  status_label: string;
  derived_state: string | null;
  is_reversed: boolean;
  is_reversal: boolean;
  category_id: string | null;
  category?: TransactionCategorySummary | null;
  account_summary: string;
  cash_bank_account_id: string | null;
  cash_bank_account?: TransactionCashBankSummary | null;
  source_account_id: string | null;
  source_account?: TransactionCashBankSummary | null;
  destination_account_id: string | null;
  destination_account?: TransactionCashBankSummary | null;
  payment_method_id: string | null;
  payment_method?: TransactionPaymentMethodSummary | null;
  related_party_id: string | null;
  related_party?: TransactionRelatedPartySummary | null;
  journal_entry_id: string | null;
  journal_entry?: {
    id: string;
    journal_number: string | null;
    journal_date: string;
    status: JournalStatus;
    derived_state: string | null;
    is_reversed: boolean;
    reversal_of_id: string | null;
    reversal_journal_id: string | null;
  } | null;
  created_by: string;
  creator?: TransactionUserSummary | null;
  posted_by: string | null;
  poster?: TransactionUserSummary | null;
  posted_at: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface ListUnifiedTransactionsParams {
  search?: string;
  type?: UnifiedTransactionType | "";
  status?: UnifiedTransactionStatusFilter | "";
  date_from?: string;
  date_to?: string;
  min_amount?: string;
  max_amount?: string;
  category_id?: string;
  cash_bank_account_id?: string;
  related_party_id?: string;
  created_by?: string;
  sort_by?:
    | "transaction_date"
    | "created_at"
    | "amount"
    | "transaction_number"
    | "transaction_type"
    | "status";
  sort_direction?: "asc" | "desc";
  page?: number;
  per_page?: number;
}

export interface UnifiedTransactionListResponse {
  transactions: UnifiedTransactionItem[];
  meta: PaginationMeta;
}

export interface TransactionResponse {
  message?: string;
  transaction: FinancialTransaction;
}

// --- General Journal (Phase 6A / 6B / 6C) ---

export interface JournalEntryLine {
  id: string;
  journal_entry_id: string;
  account_id: string;
  account?: AccountSummary | null;
  description: string | null;
  debit: string;
  credit: string;
  line_number: number;
  created_at: string | null;
  updated_at: string | null;
}

export interface JournalReferenceSummary {
  id: string;
  journal_number: string | null;
  journal_date: string;
  description: string;
  status: JournalStatus;
  posted_at?: string | null;
}

export interface JournalEntry {
  id: string;
  workspace_id: string;
  journal_number: string | null;
  journal_date: string;
  description: string;
  reference_number: string | null;
  status: JournalStatus;
  status_label: string;
  derived_state: string | null;
  is_balanced: boolean;
  is_reversed: boolean;
  is_reversal: boolean;
  total_debit: string;
  total_credit: string;
  created_by: string;
  creator?: TransactionUserSummary | null;
  posted_by: string | null;
  poster?: TransactionUserSummary | null;
  posted_at: string | null;
  reversal_of_id: string | null;
  original_journal?: JournalReferenceSummary | null;
  reversal_journal_id?: string | null;
  reversal_journal?: JournalReferenceSummary | null;
  reversed_at: string | null;
  reversed_by: string | null;
  reverser?: TransactionUserSummary | null;
  reversal_reason?: string | null;
  financial_transaction?: {
    id: string;
    transaction_number: string | null;
    transaction_type: TransactionType;
  } | null;
  lines_count?: number;
  lines?: JournalEntryLine[];
  created_at: string | null;
  updated_at: string | null;
}

export interface ListJournalsParams {
  search?: string;
  status?: JournalStatus | "";
  date_from?: string;
  date_to?: string;
  sort_by?: "journal_date" | "created_at";
  sort_direction?: "asc" | "desc";
  page?: number;
  per_page?: number;
}

export interface JournalLinePayload {
  account_id: string;
  description?: string | null;
  debit: string;
  credit: string;
}

export interface JournalPayload {
  journal_date: string;
  description: string;
  reference_number?: string | null;
  lines: JournalLinePayload[];
}

export interface JournalListResponse {
  journals: JournalEntry[];
  meta: PaginationMeta;
}

export interface JournalResponse {
  message?: string;
  journal: JournalEntry;
}
