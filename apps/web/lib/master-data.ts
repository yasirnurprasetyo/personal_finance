import type {
  AccountType,
  CashBankAccountType,
  CategoryType,
  NormalBalance,
  PartyType,
  PaymentMethodType,
} from "@/types/master-data";

export const ACCOUNT_TYPE_OPTIONS: Array<{
  value: AccountType;
  label: string;
  normalBalance: NormalBalance;
}> = [
  { value: "ASSET", label: "Aset", normalBalance: "DEBIT" },
  { value: "LIABILITY", label: "Liabilitas", normalBalance: "CREDIT" },
  { value: "EQUITY", label: "Ekuitas", normalBalance: "CREDIT" },
  { value: "INCOME", label: "Pendapatan", normalBalance: "CREDIT" },
  { value: "EXPENSE", label: "Beban", normalBalance: "DEBIT" },
];

export const ACCOUNT_TYPE_LABELS: Record<AccountType, string> = {
  ASSET: "Aset",
  LIABILITY: "Liabilitas",
  EQUITY: "Ekuitas",
  INCOME: "Pendapatan",
  EXPENSE: "Beban",
};

export const NORMAL_BALANCE_OPTIONS: Array<{
  value: NormalBalance;
  label: string;
}> = [
  { value: "DEBIT", label: "Debit" },
  { value: "CREDIT", label: "Kredit" },
];

export const NORMAL_BALANCE_LABELS: Record<NormalBalance, string> = {
  DEBIT: "Debit",
  CREDIT: "Kredit",
};

export function getExpectedNormalBalance(accountType: AccountType): NormalBalance {
  const match = ACCOUNT_TYPE_OPTIONS.find((item) => item.value === accountType);
  return match ? match.normalBalance : "DEBIT";
}

export const CATEGORY_TYPE_OPTIONS: Array<{
  value: CategoryType;
  label: string;
}> = [
  { value: "INCOME", label: "Pemasukan" },
  { value: "EXPENSE", label: "Pengeluaran" },
];

export const CATEGORY_TYPE_LABELS: Record<CategoryType, string> = {
  INCOME: "Pemasukan",
  EXPENSE: "Pengeluaran",
};

export const CASH_BANK_TYPE_OPTIONS: Array<{
  value: CashBankAccountType;
  label: string;
}> = [
  { value: "CASH", label: "Kas" },
  { value: "BANK", label: "Bank" },
  { value: "E_WALLET", label: "E-Wallet" },
];

export const CASH_BANK_TYPE_LABELS: Record<CashBankAccountType, string> = {
  CASH: "Kas",
  BANK: "Bank",
  E_WALLET: "E-Wallet",
};

export const PARTY_TYPE_OPTIONS: Array<{
  value: PartyType;
  label: string;
}> = [
  { value: "CUSTOMER", label: "Pelanggan" },
  { value: "SUPPLIER", label: "Pemasok" },
  { value: "EMPLOYEE", label: "Karyawan" },
  { value: "OTHER", label: "Lainnya" },
];

export const PARTY_TYPE_LABELS: Record<PartyType, string> = {
  CUSTOMER: "Pelanggan",
  SUPPLIER: "Pemasok",
  EMPLOYEE: "Karyawan",
  OTHER: "Lainnya",
};

export const PAYMENT_METHOD_TYPE_OPTIONS: Array<{
  value: PaymentMethodType;
  label: string;
}> = [
  { value: "CASH", label: "Tunai" },
  { value: "BANK_TRANSFER", label: "Transfer Bank" },
  { value: "DEBIT_CARD", label: "Kartu Debit" },
  { value: "CREDIT_CARD", label: "Kartu Kredit" },
  { value: "E_WALLET", label: "E-Wallet" },
  { value: "OTHER", label: "Lainnya" },
];

export const PAYMENT_METHOD_TYPE_LABELS: Record<PaymentMethodType, string> = {
  CASH: "Tunai",
  BANK_TRANSFER: "Transfer Bank",
  DEBIT_CARD: "Kartu Debit",
  CREDIT_CARD: "Kartu Kredit",
  E_WALLET: "E-Wallet",
  OTHER: "Lainnya",
};

