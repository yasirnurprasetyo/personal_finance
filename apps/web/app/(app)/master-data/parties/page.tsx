"use client";

import * as React from "react";
import {
  Eye,
  MoreHorizontal,
  Pencil,
  Plus,
  RefreshCw,
  Trash2,
} from "lucide-react";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import { MasterDataFilters } from "@/components/master-data/master-data-filters";
import { MasterDataPageShell } from "@/components/master-data/master-data-page-shell";
import { MasterDataTable } from "@/components/master-data/master-data-table";
import {
  RelatedPartyDetailDialog,
  RelatedPartyFormDialog,
} from "@/components/master-data/related-party-dialogs";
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
  deleteRelatedPartyRequest,
  listRelatedPartiesRequest,
} from "@/lib/api-client";
import { PARTY_TYPE_LABELS, PARTY_TYPE_OPTIONS } from "@/lib/master-data";
import { canActorManageMasterData } from "@/lib/roles";
import type { PartyType, RelatedParty } from "@/types/master-data";

const PAGE_SIZE = 15;

export default function RelatedPartiesPage() {
  const { currentWorkspace, workspaceVersion } = useWorkspace();
  const actorRole = currentWorkspace?.current_user_role ?? null;
  const canManage = canActorManageMasterData(actorRole);

  const [search, setSearch] = React.useState("");
  const [partyTypeFilter, setPartyTypeFilter] = React.useState<
    "ALL" | PartyType
  >("ALL");
  const [statusFilter, setStatusFilter] = React.useState<
    "ALL" | "ACTIVE" | "INACTIVE"
  >("ALL");
  const [page, setPage] = React.useState(1);

  const [formOpen, setFormOpen] = React.useState(false);
  const [formMode, setFormMode] = React.useState<"create" | "edit">("create");
  const [selectedParty, setSelectedParty] = React.useState<RelatedParty | null>(
    null,
  );
  const [detailPartyId, setDetailPartyId] = React.useState<string | null>(null);
  const [deleteTarget, setDeleteTarget] = React.useState<RelatedParty | null>(
    null,
  );

  React.useEffect(() => {
    setSearch("");
    setPartyTypeFilter("ALL");
    setStatusFilter("ALL");
    setPage(1);
    setFormOpen(false);
    setSelectedParty(null);
    setDetailPartyId(null);
    setDeleteTarget(null);
  }, [currentWorkspace?.id, workspaceVersion]);

  const isActiveParam =
    statusFilter === "ALL" ? null : statusFilter === "ACTIVE";

  const fetchList = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listRelatedPartiesRequest(
        workspaceId,
        {
          search: search.trim() || undefined,
          party_type: partyTypeFilter === "ALL" ? undefined : partyTypeFilter,
          is_active: isActiveParam,
          page,
          per_page: PAGE_SIZE,
        },
        signal,
      ),
    [search, partyTypeFilter, isActiveParam, page],
  );

  const { data, isLoading, error, refetch } = useWorkspaceQuery({
    fetcher: fetchList,
    defaultErrorMessage: "Gagal memuat daftar pihak terkait.",
  });

  const parties = data?.parties ?? [];

  return (
    <MasterDataPageShell
      title="Pihak Terkait"
      description="Kelola data pelanggan, pemasok, karyawan, dan pihak lain yang relevan untuk transaksi workspace."
      breadcrumbLabel="Pihak Terkait"
      actions={
        <div className="flex flex-wrap items-center gap-2">
          <Button
            type="button"
            variant="outline"
            size="icon"
            aria-label="Muat ulang daftar pihak terkait"
            disabled={isLoading}
            onClick={() => void refetch()}
          >
            <RefreshCw className="h-4 w-4" />
          </Button>
          {canManage ? (
            <Button
              type="button"
              onClick={() => {
                setFormMode("create");
                setSelectedParty(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Pihak Terkait</span>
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
        searchPlaceholder="Cari nama pihak terkait..."
        filterArea={
          <MasterDataFilters
            typeValue={partyTypeFilter}
            onTypeChange={(value) => {
              setPartyTypeFilter(value as "ALL" | PartyType);
              setPage(1);
            }}
            typeOptions={PARTY_TYPE_OPTIONS}
            typePlaceholder="Semua Jenis Pihak"
            typeAriaLabel="Filter berdasarkan jenis pihak"
            statusValue={statusFilter}
            onStatusChange={(value) => {
              setStatusFilter(value);
              setPage(1);
            }}
          />
        }
        isLoading={isLoading}
        loadingColumnCount={6}
        loadingRowCount={5}
        isError={Boolean(error)}
        errorMessage={error ?? undefined}
        onRetry={() => void refetch()}
        isEmpty={!isLoading && !error && parties.length === 0}
        emptyTitle="Belum ada pihak terkait"
        emptyDescription={
          search || partyTypeFilter !== "ALL" || statusFilter !== "ALL"
            ? "Tidak ada pihak terkait yang sesuai dengan pencarian atau filter."
            : "Tambahkan pelanggan, pemasok, karyawan, atau kontak lainnya untuk workspace ini."
        }
        emptyAction={
          canManage &&
          !search &&
          partyTypeFilter === "ALL" &&
          statusFilter === "ALL" ? (
            <Button
              type="button"
              size="sm"
              onClick={() => {
                setFormMode("create");
                setSelectedParty(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Pihak Terkait Pertama</span>
            </Button>
          ) : undefined
        }
        pagination={
          data?.meta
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
              <TableHead>Nama</TableHead>
              <TableHead>Jenis Pihak</TableHead>
              <TableHead>Email</TableHead>
              <TableHead>Nomor Telepon</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {parties.map((party) => (
              <TableRow key={party.id}>
                <TableCell className="font-medium text-foreground">
                  {party.name}
                </TableCell>
                <TableCell>
                  <Badge variant="outline">
                    {PARTY_TYPE_LABELS[party.party_type]}
                  </Badge>
                </TableCell>
                <TableCell className="text-muted-foreground">
                  {party.email ?? "-"}
                </TableCell>
                <TableCell className="text-muted-foreground">
                  {party.phone ?? "-"}
                </TableCell>
                <TableCell>
                  <StatusBadge isActive={party.is_active} />
                </TableCell>
                <TableCell className="text-right">
                  <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Aksi untuk ${party.name}`}
                      >
                        <MoreHorizontal className="h-4 w-4" />
                      </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                      <DropdownMenuLabel>Aksi Pihak Terkait</DropdownMenuLabel>
                      <DropdownMenuSeparator />
                      <DropdownMenuItem
                        onClick={() => setDetailPartyId(party.id)}
                      >
                        <Eye className="h-4 w-4" />
                        <span>Lihat Detail</span>
                      </DropdownMenuItem>
                      {canManage ? (
                        <>
                          <DropdownMenuItem
                            onClick={() => {
                              setFormMode("edit");
                              setSelectedParty(party);
                              setFormOpen(true);
                            }}
                          >
                            <Pencil className="h-4 w-4" />
                            <span>Ubah</span>
                          </DropdownMenuItem>
                          <DropdownMenuSeparator />
                          <DropdownMenuItem
                            onClick={() => setDeleteTarget(party)}
                            className="text-destructive focus:text-destructive"
                          >
                            <Trash2 className="h-4 w-4" />
                            <span>Hapus</span>
                          </DropdownMenuItem>
                        </>
                      ) : null}
                    </DropdownMenuContent>
                  </DropdownMenu>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </MasterDataTable>

      {currentWorkspace ? (
        <>
          <RelatedPartyFormDialog
            open={formOpen}
            onOpenChange={setFormOpen}
            workspaceId={currentWorkspace.id}
            mode={formMode}
            party={selectedParty}
            onSuccess={refetch}
          />

          <RelatedPartyDetailDialog
            open={Boolean(detailPartyId)}
            onOpenChange={(open) => {
              if (!open) {
                setDetailPartyId(null);
              }
            }}
            workspaceId={currentWorkspace.id}
            partyId={detailPartyId}
          />

          <ConfirmDeleteDialog
            open={Boolean(deleteTarget)}
            onOpenChange={(open) => {
              if (!open) {
                setDeleteTarget(null);
              }
            }}
            title="Hapus Pihak Terkait"
            description={
              deleteTarget
                ? `Apakah Anda yakin ingin menghapus "${deleteTarget.name}"?`
                : ""
            }
            warningText="Jika pihak terkait sudah digunakan pada transaksi mendatang, penghapusan akan ditolak dan Anda disarankan menonaktifkan statusnya."
            onConfirm={async () => {
              if (!deleteTarget) {
                return;
              }
              const res = await deleteRelatedPartyRequest(
                currentWorkspace.id,
                deleteTarget.id,
              );
              await refetch();
              return res.message;
            }}
          />
        </>
      ) : null}
    </MasterDataPageShell>
  );
}
