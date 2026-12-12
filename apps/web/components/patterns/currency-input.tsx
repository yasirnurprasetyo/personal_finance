"use client";

import * as React from "react";
import { Input, type InputProps } from "@/components/ui/input";
import { formatIdrInputDisplay, normalizeIdrInput } from "@/lib/format";
import { cn } from "@/lib/utils";

export interface CurrencyInputProps
  extends Omit<InputProps, "value" | "onChange" | "type" | "inputMode"> {
  /** Nilai nominal desimal standar (misalnya "1500000" atau "1500000.50") */
  value: string;
  onValueChange: (normalizedValue: string) => void;
}

/**
 * Input nominal mata uang IDR standar dengan pemisah ribuan Indonesia
 * dan output string desimal yang aman dari galat floating-point.
 */
export const CurrencyInput = React.forwardRef<
  HTMLInputElement,
  CurrencyInputProps
>(({ value, onValueChange, className, placeholder = "0", ...props }, ref) => {
  const displayValue = React.useMemo(
    () => formatIdrInputDisplay(value),
    [value],
  );

  const handleChange = (event: React.ChangeEvent<HTMLInputElement>) => {
    const normalized = normalizeIdrInput(event.target.value);
    onValueChange(normalized);
  };

  return (
    <div className="relative flex items-center">
      <span
        aria-hidden="true"
        className="pointer-events-none absolute left-3 text-xs font-medium text-muted-foreground"
      >
        Rp
      </span>
      <Input
        ref={ref}
        type="text"
        inputMode="decimal"
        value={displayValue}
        onChange={handleChange}
        placeholder={placeholder}
        className={cn("pl-9 text-right font-mono tabular-nums-finance", className)}
        {...props}
      />
    </div>
  );
});
CurrencyInput.displayName = "CurrencyInput";
