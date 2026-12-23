"use client";

import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { PAYMENT_METHOD_TYPE_LABELS } from "@/lib/master-data";
import type { PaymentMethod } from "@/types/master-data";

interface PaymentMethodSelectProps {
  id?: string;
  value: string;
  onValueChange: (value: string) => void;
  paymentMethods: PaymentMethod[];
  placeholder?: string;
  disabled?: boolean;
  invalid?: boolean;
}

export function PaymentMethodSelect({
  id,
  value,
  onValueChange,
  paymentMethods,
  placeholder = "Pilih metode pembayaran",
  disabled = false,
  invalid = false,
}: PaymentMethodSelectProps) {
  return (
    <Select value={value} onValueChange={onValueChange} disabled={disabled}>
      <SelectTrigger id={id} invalid={invalid}>
        <SelectValue placeholder={placeholder} />
      </SelectTrigger>
      <SelectContent>
        {paymentMethods.length === 0 ? (
          <SelectItem value="__EMPTY__" disabled>
            Belum ada metode pembayaran aktif
          </SelectItem>
        ) : (
          paymentMethods.map((method) => (
            <SelectItem key={method.id} value={method.id}>
              {method.name} ({PAYMENT_METHOD_TYPE_LABELS[method.method_type]})
            </SelectItem>
          ))
        )}
      </SelectContent>
    </Select>
  );
}
