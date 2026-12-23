"use client";

import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { ACCOUNT_TYPE_LABELS, CASH_BANK_TYPE_LABELS } from "@/lib/master-data";
import type { Account, CashBankAccount } from "@/types/master-data";

interface CashBankAccountSelectProps {
  id?: string;
  value: string;
  onValueChange: (value: string) => void;
  accounts: CashBankAccount[];
  excludeId?: string;
  placeholder?: string;
  disabled?: boolean;
  invalid?: boolean;
}

export function CashBankAccountSelect({
  id,
  value,
  onValueChange,
  accounts,
  excludeId,
  placeholder = "Pilih akun Kas & Bank",
  disabled = false,
  invalid = false,
}: CashBankAccountSelectProps) {
  const filtered = excludeId
    ? accounts.filter((item) => item.id !== excludeId)
    : accounts;

  return (
    <Select
      value={value}
      onValueChange={onValueChange}
      disabled={disabled}
    >
      <SelectTrigger id={id} invalid={invalid}>
        <SelectValue placeholder={placeholder} />
      </SelectTrigger>
      <SelectContent>
        {filtered.length === 0 ? (
          <SelectItem value="__EMPTY__" disabled>
            Belum ada akun Kas & Bank aktif
          </SelectItem>
        ) : (
          filtered.map((account) => (
            <SelectItem key={account.id} value={account.id}>
              [{CASH_BANK_TYPE_LABELS[account.account_type]}] {account.name}
              {account.account_number ? ` (${account.account_number})` : ""}
            </SelectItem>
          ))
        )}
      </SelectContent>
    </Select>
  );
}

interface CoaAccountSelectProps {
  id?: string;
  value: string;
  onValueChange: (value: string) => void;
  accounts: Account[];
  placeholder?: string;
  disabled?: boolean;
  invalid?: boolean;
}

export function AccountSelect({
  id,
  value,
  onValueChange,
  accounts,
  placeholder = "Pilih akun COA",
  disabled = false,
  invalid = false,
}: CoaAccountSelectProps) {
  return (
    <Select value={value} onValueChange={onValueChange} disabled={disabled}>
      <SelectTrigger id={id} invalid={invalid}>
        <SelectValue placeholder={placeholder} />
      </SelectTrigger>
      <SelectContent>
        {accounts.length === 0 ? (
          <SelectItem value="__EMPTY__" disabled>
            Belum ada akun COA aktif
          </SelectItem>
        ) : (
          accounts.map((account) => (
            <SelectItem key={account.id} value={account.id}>
              {account.code} — {account.name} (
              {ACCOUNT_TYPE_LABELS[account.account_type]})
            </SelectItem>
          ))
        )}
      </SelectContent>
    </Select>
  );
}
