"use client";

import * as React from "react";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";

export interface FilterOption {
  value: string;
  label: string;
}

interface MasterDataFiltersProps {
  typeValue?: string;
  onTypeChange?: (value: string) => void;
  typeOptions?: FilterOption[];
  typePlaceholder?: string;
  typeAriaLabel?: string;
  statusValue: "ALL" | "ACTIVE" | "INACTIVE";
  onStatusChange: (value: "ALL" | "ACTIVE" | "INACTIVE") => void;
  extraFilters?: React.ReactNode;
}

export function MasterDataFilters({
  typeValue,
  onTypeChange,
  typeOptions,
  typePlaceholder = "Semua Jenis",
  typeAriaLabel = "Filter berdasarkan jenis",
  statusValue,
  onStatusChange,
  extraFilters,
}: MasterDataFiltersProps) {
  return (
    <>
      {onTypeChange && typeOptions ? (
        <Select value={typeValue ?? "ALL"} onValueChange={onTypeChange}>
          <SelectTrigger
            aria-label={typeAriaLabel}
            className="h-9 w-full sm:w-[190px]"
          >
            <SelectValue placeholder={typePlaceholder} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="ALL">{typePlaceholder}</SelectItem>
            {typeOptions.map((option) => (
              <SelectItem key={option.value} value={option.value}>
                {option.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      ) : null}

      <Select
        value={statusValue}
        onValueChange={(value) =>
          onStatusChange(value as "ALL" | "ACTIVE" | "INACTIVE")
        }
      >
        <SelectTrigger
          aria-label="Filter berdasarkan status"
          className="h-9 w-full sm:w-[160px]"
        >
          <SelectValue placeholder="Semua Status" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="ALL">Semua Status</SelectItem>
          <SelectItem value="ACTIVE">Aktif</SelectItem>
          <SelectItem value="INACTIVE">Nonaktif</SelectItem>
        </SelectContent>
      </Select>

      {extraFilters}
    </>
  );
}
