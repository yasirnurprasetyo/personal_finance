"use client";

import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import type { Category } from "@/types/master-data";

interface CategorySelectProps {
  id?: string;
  value: string;
  onValueChange: (value: string) => void;
  categories: Category[];
  placeholder?: string;
  emptyLabel?: string;
  disabled?: boolean;
  invalid?: boolean;
}

export function CategorySelect({
  id,
  value,
  onValueChange,
  categories,
  placeholder = "Pilih kategori",
  emptyLabel = "Belum ada kategori aktif",
  disabled = false,
  invalid = false,
}: CategorySelectProps) {
  return (
    <Select value={value} onValueChange={onValueChange} disabled={disabled}>
      <SelectTrigger id={id} invalid={invalid}>
        <SelectValue placeholder={placeholder} />
      </SelectTrigger>
      <SelectContent>
        {categories.length === 0 ? (
          <SelectItem value="__EMPTY__" disabled>
            {emptyLabel}
          </SelectItem>
        ) : (
          categories.map((category) => (
            <SelectItem key={category.id} value={category.id}>
              {category.name}
              {category.linked_coa
                ? ` (${category.linked_coa.code} — ${category.linked_coa.name})`
                : " (Belum tertaut COA)"}
            </SelectItem>
          ))
        )}
      </SelectContent>
    </Select>
  );
}
