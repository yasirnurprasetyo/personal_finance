"use client";

import * as React from "react";
import { AlertCircle, ArrowRight, Loader2, ShieldAlert } from "lucide-react";
import { toast } from "sonner";
import { FormFieldWrapper } from "@/components/patterns/form-field";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  ApiError,
  updateWorkspaceMemberRoleRequest,
} from "@/lib/api-client";
import {
  getAllowedTargetRolesForActor,
  WORKSPACE_ROLE_META,
} from "@/lib/roles";
import type { WorkspaceMember, WorkspaceRole } from "@/types/workspace";

interface ChangeRoleDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  actorRole: WorkspaceRole | null | undefined;
  member: WorkspaceMember | null;
  isSelf: boolean;
  onSuccess: () => Promise<void>;
}

export function ChangeRoleDialog({
  open,
  onOpenChange,
  workspaceId,
  actorRole,
  member,
  isSelf,
  onSuccess,
}: ChangeRoleDialogProps) {
  const allowedRoles = React.useMemo(
    () =>
      member
        ? getAllowedTargetRolesForActor(actorRole, member.role, isSelf)
        : [],
    [actorRole, member, isSelf],
  );

  const [targetRole, setTargetRole] = React.useState<WorkspaceRole | "">("");
  const [isSubmitting, setIsSubmitting] = React.useState(false);
  const [errorMessage, setErrorMessage] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (open) {
      setTargetRole(allowedRoles[0] ?? "");
      setErrorMessage(null);
    }
  }, [open, allowedRoles]);

  const handleConfirm = async () => {
    if (!member || !targetRole) {
      return;
    }

    setIsSubmitting(true);
    setErrorMessage(null);
    try {
      await updateWorkspaceMemberRoleRequest(workspaceId, member.id, {
        role: targetRole,
      });
      toast.success(
        `Peran ${member.user?.name ?? "anggota"} diubah menjadi ${WORKSPACE_ROLE_META[targetRole].label}.`,
      );
      await onSuccess();
      onOpenChange(false);
    } catch (error) {
      const message =
        error instanceof ApiError
          ? error.message
          : "Gagal mengubah peran anggota. Silakan coba kembali.";
      setErrorMessage(message);
      toast.error(message);
    } finally {
      setIsSubmitting(false);
    }
  };

  if (!member) {
    return null;
  }

  const currentMeta = WORKSPACE_ROLE_META[member.role];
  const targetMeta = targetRole ? WORKSPACE_ROLE_META[targetRole] : null;

  return (
    <Dialog
      open={open}
      onOpenChange={(nextOpen) => {
        if (!isSubmitting) {
          onOpenChange(nextOpen);
        }
      }}
    >
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Ubah Peran Anggota</DialogTitle>
          <DialogDescription>
            Perubahan peran berlaku langsung untuk{" "}
            <span className="font-medium text-foreground">
              {member.user?.name ?? member.user_id}
            </span>{" "}
            ({member.user?.email ?? "-"}).
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          {errorMessage ? (
            <Alert variant="destructive">
              <AlertCircle className="h-4 w-4" />
              <AlertTitle>Gagal memperbarui peran</AlertTitle>
              <AlertDescription>{errorMessage}</AlertDescription>
            </Alert>
          ) : null}

          <div className="flex flex-wrap items-center gap-2 rounded-md border border-border bg-muted/40 p-3 text-sm">
            <div className="space-y-1">
              <p className="text-xs text-muted-foreground">Peran Saat Ini</p>
              <Badge variant={currentMeta.badgeVariant}>
                {currentMeta.label}
              </Badge>
            </div>
            {targetMeta ? (
              <>
                <ArrowRight className="mx-2 h-4 w-4 text-muted-foreground" />
                <div className="space-y-1">
                  <p className="text-xs text-muted-foreground">Peran Baru</p>
                  <Badge variant={targetMeta.badgeVariant}>
                    {targetMeta.label}
                  </Badge>
                </div>
              </>
            ) : null}
          </div>

          {allowedRoles.length === 0 ? (
            <Alert variant="warning">
              <ShieldAlert className="h-4 w-4" />
              <AlertTitle>Perubahan tidak tersedia</AlertTitle>
              <AlertDescription>
                Peran Anda saat ini tidak memiliki izin untuk mengubah peran
                anggota ini.
              </AlertDescription>
            </Alert>
          ) : (
            <FormFieldWrapper
              id="target-member-role"
              label="Pilih Peran Baru"
              required
              hint={targetMeta?.summary}
            >
              <Select
                value={targetRole}
                onValueChange={(value) => setTargetRole(value as WorkspaceRole)}
                disabled={isSubmitting}
              >
                <SelectTrigger id="target-member-role">
                  <SelectValue placeholder="Pilih peran baru" />
                </SelectTrigger>
                <SelectContent>
                  {allowedRoles.map((role) => (
                    <SelectItem key={role} value={role}>
                      {WORKSPACE_ROLE_META[role].label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormFieldWrapper>
          )}
        </div>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            disabled={isSubmitting}
            onClick={() => onOpenChange(false)}
          >
            Batal
          </Button>
          <Button
            type="button"
            disabled={isSubmitting || !targetRole || allowedRoles.length === 0}
            onClick={() => void handleConfirm()}
          >
            {isSubmitting ? (
              <>
                <Loader2 className="h-4 w-4 animate-spin" />
                <span>Menyimpan...</span>
              </>
            ) : (
              <span>Konfirmasi Ubah Peran</span>
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
