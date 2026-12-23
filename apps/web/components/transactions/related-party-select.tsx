"use client";

import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { PARTY_TYPE_LABELS } from "@/lib/master-data";
import type { RelatedParty } from "@/types/master-data";

interface RelatedPartySelectProps {
  id?: string;
  value: string;
  onValueChange: (value: string) => void;
  parties: RelatedParty[];
  placeholder?: string;
  disabled?: boolean;
  invalid?: boolean;
}

export function RelatedPartySelect({
  id,
  value,
  onValueChange,
  parties,
  placeholder = "Tanpa pihak terkait (opsional)",
  disabled = false,
  invalid = false,
}: RelatedPartySelectProps) {
  return (
    <Select
      value={value || "NONE"}
      onValueChange={(nextValue) =>
        onValueChange(nextValue === "NONE" ? "" : nextValue)
      }
      disabled={disabled}
    >
      <SelectTrigger id={id} invalid={invalid}>
        <SelectValue placeholder={placeholder} />
      </SelectTrigger>
      <SelectContent>
        <SelectItem value="NONE">Tanpa pihak terkait</SelectItem>
        {parties.map((party) => (
          <SelectItem key={party.id} value={party.id}>
            {party.name} ({PARTY_TYPE_LABELS[party.party_type]})
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}
