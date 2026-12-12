"use client";

import * as React from "react";
import {
  AlertCircle,
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  Inbox,
  Search,
} from "lucide-react";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Pagination,
  PaginationContent,
  PaginationItem,
  PaginationNext,
  PaginationPrevious,
} from "@/components/ui/pagination";
import { Skeleton } from "@/components/ui/skeleton";
import { Table, TableBody, TableCell, TableRow } from "@/components/ui/table";
import { cn } from "@/lib/utils";

export type SortDirection = "asc" | "desc" | null;

export interface SortableHeaderProps {
  label: string;
  direction?: SortDirection;
  onSort?: () => void;
  className?: string;
}

export function SortableHeader({
  label,
  direction = null,
  onSort,
  className,
}: SortableHeaderProps) {
  if (!onSort) {
    return <span className={className}>{label}</span>;
  }

  return (
    <button
      type="button"
      onClick={onSort}
      className={cn(
        "inline-flex items-center gap-1.5 text-left text-xs font-semibold uppercase tracking-wide text-muted-foreground transition-colors hover:text-foreground",
        className,
      )}
    >
      <span>{label}</span>
      {direction === "asc" ? (
        <ArrowUp className="h-3.5 w-3.5 text-primary" />
      ) : direction === "desc" ? (
        <ArrowDown className="h-3.5 w-3.5 text-primary" />
      ) : (
        <ArrowUpDown className="h-3.5 w-3.5 opacity-60" />
      )}
    </button>
  );
}

export interface DataTablePaginationMeta {
  page: number;
  pageSize: number;
  totalItems: number;
  onPageChange: (nextPage: number) => void;
}

export interface DataTableShellProps {
  searchValue?: string;
  onSearchChange?: (value: string) => void;
  searchPlaceholder?: string;
  filterArea?: React.ReactNode;
  toolbarActions?: React.ReactNode;
  isLoading?: boolean;
  loadingRowCount?: number;
  loadingColumnCount?: number;
  isError?: boolean;
  errorMessage?: string;
  onRetry?: () => void;
  isEmpty?: boolean;
  emptyTitle?: string;
  emptyDescription?: string;
  emptyAction?: React.ReactNode;
  pagination?: DataTablePaginationMeta;
  children: React.ReactNode;
  className?: string;
}

/**
 * Standar kerangka tabel data:
 * - Search field & area filter
 * - Overflow responsif untuk layar kecil
 * - State loading (skeleton), empty, dan error yang konsisten
 * - Pagination Bahasa Indonesia
 */
export function DataTableShell({
  searchValue,
  onSearchChange,
  searchPlaceholder = "Cari data...",
  filterArea,
  toolbarActions,
  isLoading = false,
  loadingRowCount = 5,
  loadingColumnCount = 4,
  isError = false,
  errorMessage = "Gagal memuat data. Silakan coba kembali.",
  onRetry,
  isEmpty = false,
  emptyTitle = "Belum ada data",
  emptyDescription = "Data yang Anda cari belum tersedia.",
  emptyAction,
  pagination,
  children,
  className,
}: DataTableShellProps) {
  const showToolbar =
    onSearchChange !== undefined ||
    filterArea !== undefined ||
    toolbarActions !== undefined;

  const totalPages = pagination
    ? Math.max(1, Math.ceil(pagination.totalItems / pagination.pageSize))
    : 1;
  const startItem =
    pagination && pagination.totalItems > 0
      ? (pagination.page - 1) * pagination.pageSize + 1
      : 0;
  const endItem = pagination
    ? Math.min(pagination.page * pagination.pageSize, pagination.totalItems)
    : 0;

  return (
    <div
      className={cn(
        "rounded-lg border border-border bg-card shadow-surface",
        className,
      )}
    >
      {showToolbar ? (
        <div className="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center">
            {onSearchChange !== undefined ? (
              <div className="relative w-full sm:max-w-xs">
                <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-muted-foreground" />
                <Input
                  type="search"
                  value={searchValue ?? ""}
                  onChange={(e) => onSearchChange(e.target.value)}
                  placeholder={searchPlaceholder}
                  className="pl-9"
                  aria-label={searchPlaceholder}
                />
              </div>
            ) : null}
            {filterArea ? (
              <div className="flex flex-wrap items-center gap-2">
                {filterArea}
              </div>
            ) : null}
          </div>
          {toolbarActions ? (
            <div className="flex items-center gap-2">{toolbarActions}</div>
          ) : null}
        </div>
      ) : null}

      {isError ? (
        <div className="p-4">
          <Alert variant="destructive">
            <AlertCircle className="h-4 w-4" />
            <AlertTitle>Terjadi kesalahan</AlertTitle>
            <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <span>{errorMessage}</span>
              {onRetry ? (
                <Button type="button" variant="outline" size="sm" onClick={onRetry}>
                  Coba Lagi
                </Button>
              ) : null}
            </AlertDescription>
          </Alert>
        </div>
      ) : isLoading ? (
        <Table>
          <TableBody>
            {Array.from({ length: loadingRowCount }).map((_, rowIndex) => (
              <TableRow key={rowIndex} className="hover:bg-transparent">
                {Array.from({ length: loadingColumnCount }).map(
                  (__, colIndex) => (
                    <TableCell key={colIndex}>
                      <Skeleton className="h-4 w-full" />
                    </TableCell>
                  ),
                )}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      ) : isEmpty ? (
        <div className="flex flex-col items-center justify-center px-6 py-12 text-center">
          <div className="mb-3 rounded-full bg-muted p-3 text-muted-foreground">
            <Inbox className="h-5 w-5" />
          </div>
          <p className="text-sm font-semibold text-foreground">{emptyTitle}</p>
          <p className="mt-1 max-w-sm text-xs text-muted-foreground">
            {emptyDescription}
          </p>
          {emptyAction ? <div className="mt-4">{emptyAction}</div> : null}
        </div>
      ) : (
        children
      )}

      {pagination && !isLoading && !isError && pagination.totalItems > 0 ? (
        <div className="flex flex-col gap-3 border-t border-border px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-xs text-muted-foreground tabular-nums-finance">
            Menampilkan {startItem}–{endItem} dari {pagination.totalItems} data
          </p>
          <Pagination className="mx-0 w-auto">
            <PaginationContent>
              <PaginationItem>
                <PaginationPrevious
                  disabled={pagination.page <= 1}
                  onClick={() => pagination.onPageChange(pagination.page - 1)}
                />
              </PaginationItem>
              <PaginationItem>
                <span className="px-2 text-xs text-muted-foreground tabular-nums-finance">
                  Halaman {pagination.page} / {totalPages}
                </span>
              </PaginationItem>
              <PaginationItem>
                <PaginationNext
                  disabled={pagination.page >= totalPages}
                  onClick={() => pagination.onPageChange(pagination.page + 1)}
                />
              </PaginationItem>
            </PaginationContent>
          </Pagination>
        </div>
      ) : null}
    </div>
  );
}
