"use client";

import * as React from "react";
import {
  DataTableShell,
  type DataTableShellProps,
} from "@/components/patterns/data-table-shell";

/**
 * Pembungkus tabel Master Data yang memanfaatkan DataTableShell Phase 2.
 */
export function MasterDataTable(props: DataTableShellProps) {
  return <DataTableShell {...props} />;
}
