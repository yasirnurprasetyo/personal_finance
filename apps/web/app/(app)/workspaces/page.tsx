"use client";

import * as React from "react";
import {
  Building2,
  Calendar,
  Check,
  Edit3,
  FolderPlus,
  Loader2,
  Plus,
  RefreshCw,
  Trash2,
  UserCheck,
} from "lucide-react";
import { toast } from "sonner";
import { PageContainer } from "@/components/layout/page-container";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { WorkspaceFormDialog } from "@/components/workspace/workspace-form-dialog";
import { ApiError } from "@/lib/api-client";
import { formatDateId } from "@/lib/format";
import type { Workspace } from "@/types/workspace";

export default function WorkspacesPage() {
  const {
    workspaces,
    currentWorkspace,
    isLoading,
    isSwitching,
    error,
    refreshWorkspaces,
    switchWorkspace,
    deleteWorkspace,
  } = useWorkspace();

  const [createOpen, setCreateOpen] = React.useState(false);
  const [editingWorkspace, setEditingWorkspace] =
    React.useState<Workspace | null>(null);
  const [deletingWorkspace, setDeletingWorkspace] =
    React.useState<Workspace | null>(null);
  const [isDeleting, setIsDeleting] = React.useState(false);

  const handleSelectWorkspace = async (workspace: Workspace) => {
    if (workspace.id === currentWorkspace?.id) {
      return;
    }

    try {
      await switchWorkspace(workspace.id);
      toast.success(`Beralih ke workspace "${workspace.name}".`);
    } catch (err) {
      const msg =
        err instanceof ApiError ? err.message : "Gagal mengganti workspace.";
      toast.error(msg);
    }
  };

  const handleConfirmDelete = async () => {
    if (!deletingWorkspace) {
      return;
    }

    setIsDeleting(true);
    try {
      const deletedName = deletingWorkspace.name;
      await deleteWorkspace(deletingWorkspace.id);
      toast.success(`Workspace "${deletedName}" berhasil dihapus.`);
      setDeletingWorkspace(null);
    } catch (err) {
      const msg =
        err instanceof ApiError ? err.message : "Gagal menghapus workspace.";
      toast.error(msg);
    } finally {
      setIsDeleting(false);
    }
  };

  return (
    <PageContainer
      title="Workspace Keuangan"
      description="Kelola ruang kerja keuangan Anda dan pilih workspace aktif untuk seluruh pencatatan akuntansi."
      breadcrumbs={[
        { label: "Beranda", href: "/dashboard" },
        { label: "PENGATURAN" },
        { label: "Workspace" },
      ]}
      actions={
        <Button type="button" onClick={() => setCreateOpen(true)}>
          <Plus className="h-4 w-4" />
          <span>Buat Workspace</span>
        </Button>
      }
      isLoading={isLoading}
      isEmpty={!isLoading && !error && workspaces.length === 0}
      emptyTitle="Belum ada workspace keuangan"
      emptyDescription="Buat workspace pertama Anda (Personal, Family, atau Shared) untuk memulai lingkungan pembukuan yang terisolasi."
      emptyAction={
        <Button type="button" onClick={() => setCreateOpen(true)}>
          <FolderPlus className="h-4 w-4" />
          <span>Buat Workspace Pertama</span>
        </Button>
      }
    >
      {error ? (
        <Alert variant="destructive">
          <AlertTitle>Gagal memuat workspace</AlertTitle>
          <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <span>{error}</span>
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void refreshWorkspaces()}
            >
              <RefreshCw className="h-4 w-4" />
              <span>Muat Ulang</span>
            </Button>
          </AlertDescription>
        </Alert>
      ) : (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {workspaces.map((workspace) => {
            const isActive = currentWorkspace?.id === workspace.id;

            return (
              <Card
                key={workspace.id}
                className={
                  isActive
                    ? "border-primary/60 ring-1 ring-primary/20"
                    : undefined
                }
              >
                <CardHeader className="space-y-3">
                  <div className="flex items-start justify-between gap-2">
                    <div className="flex min-w-0 items-center gap-2.5">
                      <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <Building2 className="h-4 w-4" />
                      </div>
                      <div className="min-w-0">
                        <CardTitle className="truncate">
                          {workspace.name}
                        </CardTitle>
                        <div className="mt-1 flex flex-wrap items-center gap-1.5">
                          <Badge variant="secondary">
                            {workspace.type_label}
                          </Badge>
                          {isActive ? (
                            <Badge variant="success">Aktif</Badge>
                          ) : null}
                        </div>
                      </div>
                    </div>
                  </div>
                  <CardDescription className="line-clamp-2 min-h-[2.5rem]">
                    {workspace.description ??
                      "Tidak ada deskripsi tambahan untuk workspace ini."}
                  </CardDescription>
                </CardHeader>

                <CardContent className="space-y-2 text-xs text-muted-foreground">
                  <div className="flex items-center gap-2">
                    <UserCheck className="h-3.5 w-3.5 shrink-0" />
                    <span className="truncate">
                      Pemilik:{" "}
                      <span className="font-medium text-foreground">
                        {workspace.owner?.name ?? "Pemilik Workspace"}
                      </span>
                      {workspace.is_owner ? " (Anda)" : ""}
                    </span>
                  </div>
                  <div className="flex items-center gap-2">
                    <Calendar className="h-3.5 w-3.5 shrink-0" />
                    <span>
                      Dibuat:{" "}
                      {workspace.created_at
                        ? formatDateId(workspace.created_at)
                        : "-"}
                    </span>
                  </div>
                </CardContent>

                <CardFooter className="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-4">
                  <Button
                    type="button"
                    size="sm"
                    variant={isActive ? "secondary" : "default"}
                    disabled={isActive || isSwitching}
                    onClick={() => void handleSelectWorkspace(workspace)}
                  >
                    {isActive ? (
                      <>
                        <Check className="h-3.5 w-3.5" />
                        <span>Sedang Aktif</span>
                      </>
                    ) : (
                      <span>Pilih Workspace</span>
                    )}
                  </Button>

                  {workspace.is_owner ? (
                    <div className="flex items-center gap-1">
                      <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={`Ubah ${workspace.name}`}
                        onClick={() => setEditingWorkspace(workspace)}
                      >
                        <Edit3 className="h-4 w-4" />
                      </Button>
                      <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={`Hapus ${workspace.name}`}
                        className="text-destructive hover:text-destructive"
                        onClick={() => setDeletingWorkspace(workspace)}
                      >
                        <Trash2 className="h-4 w-4" />
                      </Button>
                    </div>
                  ) : null}
                </CardFooter>
              </Card>
            );
          })}
        </div>
      )}

      <WorkspaceFormDialog
        open={createOpen}
        onOpenChange={setCreateOpen}
        mode="create"
      />

      <WorkspaceFormDialog
        open={Boolean(editingWorkspace)}
        onOpenChange={(open) => {
          if (!open) {
            setEditingWorkspace(null);
          }
        }}
        mode="edit"
        workspace={editingWorkspace}
      />

      <Dialog
        open={Boolean(deletingWorkspace)}
        onOpenChange={(open) => {
          if (!open && !isDeleting) {
            setDeletingWorkspace(null);
          }
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Hapus Workspace</DialogTitle>
            <DialogDescription>
              Anda yakin ingin menghapus workspace{" "}
              <span className="font-semibold text-foreground">
                {deletingWorkspace?.name}
              </span>
              ? Tindakan ini bersifat permanen dan tidak dapat dibatalkan.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              disabled={isDeleting}
              onClick={() => setDeletingWorkspace(null)}
            >
              Batal
            </Button>
            <Button
              type="button"
              variant="destructive"
              disabled={isDeleting}
              onClick={() => void handleConfirmDelete()}
            >
              {isDeleting ? (
                <>
                  <Loader2 className="h-4 w-4 animate-spin" />
                  <span>Menghapus...</span>
                </>
              ) : (
                <span>Ya, Hapus Workspace</span>
              )}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </PageContainer>
  );
}
