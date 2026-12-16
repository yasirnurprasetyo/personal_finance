export type AccountType =
  | "ASSET"
  | "LIABILITY"
  | "EQUITY"
  | "INCOME"
  | "EXPENSE";

export type NormalBalance = "DEBIT" | "CREDIT";

export type CategoryType = "INCOME" | "EXPENSE";

export type CashBankAccountType = "CASH" | "BANK" | "E_WALLET";

export type PartyType = "CUSTOMER" | "SUPPLIER" | "EMPLOYEE" | "OTHER";

export type PaymentMethodType =
  | "CASH"
  | "BANK_TRANSFER"
  | "DEBIT_CARD"
  | "CREDIT_CARD"
  | "E_WALLET"
  | "OTHER";

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  tree?: boolean;
}

export interface AccountSummary {
  id: string;
  code: string;
  name: string;
  account_type: AccountType;
  normal_balance: NormalBalance;
  is_active?: boolean;
}

export interface Account {
  id: string;
  workspace_id: string;
  code: string;
  name: string;
  account_type: AccountType;
  account_type_label: string;
  normal_balance: NormalBalance;
  normal_balance_label: string;
  parent_id: string | null;
  parent?: AccountSummary | null;
  description: string | null;
  is_active: boolean;
  is_system: boolean;
  children_count?: number;
  children?: Account[];
  created_at: string | null;
  updated_at: string | null;
}

export interface ListAccountsParams {
  search?: string;
  account_type?: AccountType | "";
  is_active?: boolean | null;
  parent_id?: string;
  root_only?: boolean;
  tree?: boolean;
  page?: number;
  per_page?: number;
}

export interface AccountPayload {
  code: string;
  name: string;
  account_type: AccountType;
  normal_balance: NormalBalance;
  parent_id?: string | null;
  description?: string | null;
  is_active?: boolean;
}

export interface AccountListResponse {
  accounts: Account[];
  meta: PaginationMeta;
}

export interface AccountResponse {
  message?: string;
  account: Account;
}

export interface CategorySummary {
  id: string;
  name: string;
  type: CategoryType;
}

export interface Category {
  id: string;
  workspace_id: string;
  name: string;
  type: CategoryType;
  type_label: string;
  parent_id: string | null;
  parent?: CategorySummary | null;
  linked_coa_id: string | null;
  linked_coa?: AccountSummary | null;
  description: string | null;
  is_active: boolean;
  children_count?: number;
  children?: Category[];
  created_at: string | null;
  updated_at: string | null;
}

export interface ListCategoriesParams {
  search?: string;
  type?: CategoryType | "";
  is_active?: boolean | null;
  parent_id?: string;
  root_only?: boolean;
  tree?: boolean;
  page?: number;
  per_page?: number;
}

export interface CategoryPayload {
  name: string;
  type: CategoryType;
  parent_id?: string | null;
  linked_coa_id?: string | null;
  description?: string | null;
  is_active?: boolean;
}

export interface CategoryListResponse {
  categories: Category[];
  meta: PaginationMeta;
}

export interface CategoryResponse {
  message?: string;
  category: Category;
}

export interface CashBankAccount {
  id: string;
  workspace_id: string;
  linked_coa_id: string;
  linked_coa?: AccountSummary | null;
  name: string;
  account_type: CashBankAccountType;
  account_type_label: string;
  institution_name: string | null;
  account_number: string | null;
  has_account_number: boolean;
  description: string | null;
  is_active: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface ListCashBankParams {
  search?: string;
  account_type?: CashBankAccountType | "";
  is_active?: boolean | null;
  page?: number;
  per_page?: number;
}

export interface CashBankPayload {
  linked_coa_id: string;
  name: string;
  account_type: CashBankAccountType;
  institution_name?: string | null;
  account_number?: string | null;
  description?: string | null;
  is_active?: boolean;
}

export interface CashBankListResponse {
  cash_bank_accounts: CashBankAccount[];
  meta: PaginationMeta;
}

export interface CashBankResponse {
  message?: string;
  cash_bank_account: CashBankAccount;
}

export interface RelatedParty {
  id: string;
  workspace_id: string;
  name: string;
  party_type: PartyType;
  party_type_label: string;
  email: string | null;
  phone: string | null;
  address: string | null;
  notes: string | null;
  is_active: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface ListRelatedPartiesParams {
  search?: string;
  party_type?: PartyType | "";
  is_active?: boolean | null;
  page?: number;
  per_page?: number;
}

export interface RelatedPartyPayload {
  name: string;
  party_type: PartyType;
  email?: string | null;
  phone?: string | null;
  address?: string | null;
  notes?: string | null;
  is_active?: boolean;
}

export interface RelatedPartyListResponse {
  parties: RelatedParty[];
  meta: PaginationMeta;
}

export interface RelatedPartyResponse {
  message?: string;
  party: RelatedParty;
}

export interface PaymentMethod {
  id: string;
  workspace_id: string;
  name: string;
  method_type: PaymentMethodType;
  method_type_label: string;
  description: string | null;
  is_active: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface ListPaymentMethodsParams {
  search?: string;
  method_type?: PaymentMethodType | "";
  is_active?: boolean | null;
  page?: number;
  per_page?: number;
}

export interface PaymentMethodPayload {
  name: string;
  method_type: PaymentMethodType;
  description?: string | null;
  is_active?: boolean;
}

export interface PaymentMethodListResponse {
  payment_methods: PaymentMethod[];
  meta: PaginationMeta;
}

export interface PaymentMethodResponse {
  message?: string;
  payment_method: PaymentMethod;
}

