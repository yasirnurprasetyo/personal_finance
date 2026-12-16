"use client";

import * as React from "react";
import {
  CornerDownRight,
  Eye,
  GitFork,
  List,
  MoreHorizontal,
  Pencil,
  Plus,
  RefreshCw,
  Trash2,
} from "lucide-react";
import {
  CategoryDetailDialog,
  CategoryFormDialog,
} from "@/components/master-data/category-dialogs";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import { MasterDataFilters } from "@/components/master-data/master-data-filters";
import { MasterDataPageShell } from "@/components/master-data/master-data-page-shell";
import { MasterDataTable } from "@/components/master-data/master-data-table";
import { StatusBadge } from "@/components/master-data/status-badge";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { useWorkspaceQuery } from "@/hooks/use-workspace-resource";
import {
  deleteCategoryRequest,
  listAccountsRequest,
  listCategoriesRequest,
} from "@/lib/api-client";
import {
  CATEGORY_TYPE_LABELS,
  CATEGORY_TYPE_OPTIONS,
} from "@/lib/master-data";
import { canActorManageMasterData } from "@/lib/roles";
import type { Category, CategoryType } from "@/types/master-data";

const PAGE_SIZE = 15;

interface FlattenedCategoryRow {
  category: Category;
  depth: number;
}

function flattenCategoryTree(
  nodes: Category[],
  depth = 0,
): FlattenedCategoryRow[] {
  const rows: FlattenedCategoryRow[] = [];
  for (const node of nodes) {
    rows.push({ category: node, depth });
    if (node.children && node.children.length > 0) {
      rows.push(...flattenCategoryTree(node.children, depth + 1));
    }
  }
  return rows;
}

export default function CategoriesPage() {
  const { currentWorkspace, workspaceVersion } = useWorkspace();
  const actorRole = currentWorkspace?.current_user_role ?? null;
  const canManage = canActorManageMasterData(actorRole);

  const [search, setSearch] = React.useState("");
  const [typeFilter, setTypeFilter] = React.useState<"ALL" | CategoryType>(
    "ALL",
  );
  const [statusFilter, setStatusFilter] = React.useState<
    "ALL" | "ACTIVE" | "INACTIVE"
  >("ALL");
  const [viewMode, setViewMode] = React.useState<"list" | "tree">("list");
  const [page, setPage] = React.useState(1);

  const [formOpen, setFormOpen] = React.useState(false);
  const [formMode, setFormMode] = React.useState<"create" | "edit">("create");
  const [selectedCategory, setSelectedCategory] =
    React.useState<Category | null>(null);
  const [detailCategoryId, setDetailCategoryId] = React.useState<string | null>(
    null,
  );
  const [deleteTarget, setDeleteTarget] = React.useState<Category | null>(null);

  React.useEffect(() => {
    setSearch("");
    setTypeFilter("ALL");
    setStatusFilter("ALL");
    setPage(1);
    setFormOpen(false);
    setSelectedCategory(null);
    setDetailCategoryId(null);
    setDeleteTarget(null);
  }, [currentWorkspace?.id, workspaceVersion]);

  const isActiveParam =
    statusFilter === "ALL" ? null : statusFilter === "ACTIVE";

  const fetchList = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listCategoriesRequest(
        workspaceId,
        {
          search: search.trim() || undefined,
          type: typeFilter === "ALL" ? undefined : typeFilter,
          is_active: isActiveParam,
          tree: viewMode === "tree" ? true : undefined,
          page: viewMode === "list" ? page : undefined,
          per_page: viewMode === "list" ? PAGE_SIZE : undefined,
        },
        signal,
      ),
    [search, typeFilter, isActiveParam, viewMode, page],
  );

  const { data, isLoading, error, refetch } = useWorkspaceQuery({
    fetcher: fetchList,
    defaultErrorMessage: "Gagal memuat daftar kategori.",
  });

  const fetchParentCandidates = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listCategoriesRequest(workspaceId, { per_page: 100 }, signal),
    [],
  );

  const { data: parentPoolData, refetch: refetchParentPool } =
    useWorkspaceQuery({
      fetcher: fetchParentCandidates,
      enabled: canManage,
      defaultErrorMessage: "Gagal memuat daftar kategori induk.",
    });

  const fetchCoaAccounts = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listAccountsRequest(workspaceId, { per_page: 100 }, signal),
    [],
  );

  const { data: coaData, refetch: refetchCoa } = useWorkspaceQuery({
    fetcher: fetchCoaAccounts,
    enabled: canManage,
    defaultErrorMessage: "Gagal memuat daftar akun COA.",
  });

  const refreshAll = React.useCallback(async () => {
    await Promise.all([
      refetch(),
      canManage ? refetchParentPool() : Promise.resolve(),
      canManage ? refetchCoa() : Promise.resolve(),
    ]);
  }, [refetch, refetchParentPool, refetchCoa, canManage]);

  const rows: FlattenedCategoryRow[] = React.useMemo(() => {
    const categories = data?.categories ?? [];
    if (viewMode === "tree") {
      return flattenCategoryTree(categories);
    }
    return categories.map((category) => ({ category, depth: 0 }));
  }, [data?.categories, viewMode]);

  return (
    <MasterDataPageShell
      title="Kategori"
      description="Kelola klasifikasi kategori pemasukan dan pengeluaran beserta hierarki dan tautan akun COA."
      breadcrumbLabel="Kategori"
      actions={
        <div className="flex flex-wrap items-center gap-2">
          <Button
            type="button"
            variant="outline"
            size="icon"
            aria-label="Muat ulang daftar kategori"
            disabled={isLoading}
            onClick={() => void refreshAll()}
          >
            <RefreshCw className="h-4 w-4" />
          </Button>
          {canManage ? (
            <Button
              type="button"
              onClick={() => {
                setFormMode("create");
                setSelectedCategory(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Kategori</span>
            </Button>
          ) : null}
        </div>
      }
    >
      <MasterDataTable
        searchValue={search}
        onSearchChange={(value) => {
          setSearch(value);
          setPage(1);
        }}
        searchPlaceholder="Cari nama kategori..."
        filterArea={
          <MasterDataFilters
            typeValue={typeFilter}
            onTypeChange={(value) => {
              setTypeFilter(value as "ALL" | CategoryType);
              setPage(1);
            }}
            typeOptions={CATEGORY_TYPE_OPTIONS.map((item) => ({
              value: item.value,
              label: item.label,
            }))}
            typePlaceholder="Semua Jenis"
            typeAriaLabel="Filter berdasarkan jenis kategori"
            statusValue={statusFilter}
            onStatusChange={(value) => {
              setStatusFilter(value);
              setPage(1);
            }}
          />
        }
        toolbarActions={
          <div
            role="group"
            aria-label="Mode tampilan daftar kategori"
            className="inline-flex rounded-md border border-border bg-muted/40 p-0.5"
          >
            <Button
              type="button"
              size="sm"
              variant={viewMode === "list" ? "secondary" : "ghost"}
              onClick={() => {
                setViewMode("list");
                setPage(1);
              }}
              className="h-7 px-2.5 text-xs"
            >
              <List className="h-3.5 w-3.5" />
              <span>Daftar</span>
            </Button>
            <Button
              type="button"
              size="sm"
              variant={viewMode === "tree" ? "secondary" : "ghost"}
              onClick={() => setViewMode("tree")}
              className="h-7 px-2.5 text-xs"
            >
              <GitFork className="h-3.5 w-3.5" />
              <span>Hierarki</span>
            </Button>
          </div>
        }
        isLoading={isLoading}
        loadingColumnCount={6}
        loadingRowCount={5}
        isError={Boolean(error)}
        errorMessage={error ?? undefined}
        onRetry={() => void refreshAll()}
        isEmpty={!isLoading && !error && rows.length === 0}
        emptyTitle="Belum ada kategori"
        emptyDescription={
          search || typeFilter !== "ALL" || statusFilter !== "ALL"
            ? "Tidak ada kategori yang sesuai dengan pencarian atau filter yang dipilih."
            : "Tambahkan kategori pemasukan atau pengeluaran untuk mulai mengklasifikasikan transaksi."
        }
        emptyAction={
          canManage &&
          !search &&
          typeFilter === "ALL" &&
          statusFilter === "ALL" ? (
            <Button
              type="button"
              size="sm"
              onClick={() => {
                setFormMode("create");
                setSelectedCategory(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Kategori Pertama</span>
            </Button>
          ) : undefined
        }
        pagination={
          viewMode === "list" && data?.meta
            ? {
                page: data.meta.current_page,
                pageSize: data.meta.per_page,
                totalItems: data.meta.total,
                onPageChange: setPage,
              }
            : undefined
        }
      >
        <Table>
          <TableHeader>
            <TableRow className="hover:bg-transparent">
              <TableHead>Nama Kategori</TableHead>
              <TableHead>Jenis</TableHead>
              <TableHead>Kategori Induk</TableHead>
              <TableHead>Akun COA Terkait</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map(({ category, depth }) => {
              const hasChildren = (category.children_count ?? 0) > 0;

              return (
                <TableRow key={category.id}>
                  <TableCell>
                    <div
                      className="flex items-center gap-1.5"
                      style={
                        viewMode === "tree" && depth > 0
                          ? { paddingLeft: `${depth * 18}px` }
                          : undefined
                      }
                    >
                      {viewMode === "tree" && depth > 0 ? (
                        <CornerDownRight className="h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                      ) : null}
                      <span className="font-medium text-foreground">
                        {category.name}
                      </span>
                    </div>
                  </TableCell>
                  <TableCell>
                    <Badge
                      variant={
                        category.type === "INCOME" ? "success" : "warning"
                      }
                    >
                      {CATEGORY_TYPE_LABELS[category.type]}
                    </Badge>
                  </TableCell>
                  <TableCell className="text-muted-foreground">
                    {category.parent ? category.parent.name : "-"}
                  </TableCell>
                  <TableCell className="text-muted-foreground">
                    {category.linked_coa
                      ? `${category.linked_coa.code} — ${category.linked_coa.name}`
                      : "-"}
                  </TableCell>
                  <TableCell>
                    <StatusBadge isActive={category.is_active} />
                  </TableCell>
                  <TableCell className="text-right">
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          aria-label={`Aksi untuk ${category.name}`}
                        >
                          <MoreHorizontal className="h-4 w-4" />
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        <DropdownMenuLabel>Aksi Kategori</DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                          onClick={() => setDetailCategoryId(category.id)}
                        >
                          <Eye className="h-4 w-4" />
                          <span>Lihat Detail</span>
                        </DropdownMenuItem>
                        {canManage ? (
                          <>
                            <DropdownMenuItem
                              onClick={() => {
                                setFormMode("edit");
                                setSelectedCategory(category);
                                setFormOpen(true);
                              }}
                            >
                              <Pencil className="h-4 w-4" />
                              <span>Ubah</span>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                              disabled={hasChildren}
                              onClick={() => setDeleteTarget(category)}
                              className="text-destructive focus:text-destructive"
                            >
                              <Trash2 className="h-4 w-4" />
                              <span>
                                {hasChildren ? "Memiliki Sub-Kategori" : "Hapus"}
                              </span>
                            </DropdownMenuItem>
                          </>
                        ) : null}
                      </DropdownMenuContent>
                    </DropdownMenu>
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </MasterDataTable>

      {currentWorkspace ? (
        <>
          <CategoryFormDialog
            open={formOpen}
            onOpenChange={setFormOpen}
            workspaceId={currentWorkspace.id}
            mode={formMode}
            category={selectedCategory}
            parentCandidates={parentPoolData?.categories ?? data?.categories ?? []}
            coaAccounts={coaData?.accounts ?? []}
            onSuccess={refreshAll}
          />

          <CategoryDetailDialog
            open={Boolean(detailCategoryId)}
            onOpenChange={(open) => {
              if (!open) {
                setDetailCategoryId(null);
              }
            }}
            workspaceId={currentWorkspace.id}
            categoryId={detailCategoryId}
          />

          <ConfirmDeleteDialog
            open={Boolean(deleteTarget)}
            onOpenChange={(open) => {
              if (!open) {
                setDeleteTarget(null);
              }
            }}
            title="Hapus Kategori"
            description={
              deleteTarget
                ? `Apakah Anda yakin ingin menghapus kategori "${deleteTarget.name}"?`
                : ""
            }
            warningText="Kategori yang masih memiliki sub-kategori tidak dapat dihapus."
            onConfirm={async () => {
              if (!deleteTarget) {
                return;
              }
              const res = await deleteCategoryRequest(
                currentWorkspace.id,
                deleteTarget.id,
              );
              await refreshAll();
              return res.message;
            }}
          />
        </>
      ) : null}
    </MasterDataPageShell>
  );
}
