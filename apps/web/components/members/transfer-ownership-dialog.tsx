"use client";

import * as React from "react";
import { AlertCircle, AlertTriangle, Crown, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { FormFieldWrapper } from "@/components/patterns/form-field";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { ApiError } from "@/lib/api-client";
import { WORKSPACE_ROLE_META } from "@/lib/roles";
import type { WorkspaceMember } from "@/types/workspace";

interface TransferOwnershipDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  workspaceName: string;
  members: WorkspaceMember[];
  currentUserId: string | undefined;
  onSuccess: () => Promise<void>;
}

export function TransferOwnershipDialog({
  open,
  onOpenChange,
  workspaceId,
  workspaceName,
  members,
  currentUserId,
  onSuccess,
}: TransferOwnershipDialogProps) {
  const { transferOwnership } = useWorkspace();

  const eligibleMembers = React.useMemo(
    () =>
      members.filter(
        (m) => m.user_id !== currentUserId && m.role !== "OWNER",
      ),
    [members, currentUserId],
  );

  const [targetUserId, setTargetUserId] = React.useState("");
  const [confirmed, setConfirmed] = React.useState(false);
  const [isSubmitting, setIsSubmitting] = React.useState(false);
  const [errorMessage, setErrorMessage] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (open) {
      setTargetUserId(eligibleMembers[0]?.user_id ?? "");
      setConfirmed(false);
      setErrorMessage(null);
    }
  }, [open, eligibleMembers]);

  const selectedMember = eligibleMembers.find(
    (m) => m.user_id === targetUserId,
  );

  const handleConfirm = async () => {
    if (!targetUserId || !confirmed) {
      return;
    }

    setIsSubmitting(true);
    setErrorMessage(null);
    try {
      await transferOwnership(workspaceId, targetUserId);
      toast.success(
        `Kepemilikan workspace "${workspaceName}" berhasil ditransfer ke ${selectedMember?.user?.name ?? "anggota terpilih"}.`,
      );
      await onSuccess();
      onOpenChange(false);
    } catch (error) {
      const message =
        error instanceof ApiError
          ? error.message
          : "Gagal mentransfer kepemilikan workspace.";
      setErrorMessage(message);
      toast.error(message);
    } finally {
      setIsSubmitting(false);
    }
  };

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
          <DialogTitle>Transfer Kepemilikan Workspace</DialogTitle>
          <DialogDescription>
            Alihkan hak Pemilik (OWNER) workspace{" "}
            <span className="font-semibold text-foreground">
              {workspaceName}
            </span>{" "}
            ke anggota aktif lain.
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          {errorMessage ? (
            <Alert variant="destructive">
              <AlertCircle className="h-4 w-4" />
              <AlertTitle>Transfer gagal</AlertTitle>
              <AlertDescription>{errorMessage}</AlertDescription>
            </Alert>
          ) : null}

          <Alert variant="warning">
            <AlertTriangle className="h-4 w-4" />
            <AlertTitle>Perubahan kepemilikan bersifat langsung</AlertTitle>
            <AlertDescription>
              Setelah transfer selesai, anggota terpilih akan menjadi{" "}
              <span className="font-semibold">Pemilik (OWNER)</span> baru dengan
              kontrol penuh, sementara peran Anda otomatis diturunkan menjadi{" "}
              <span className="font-semibold">Administrator (ADMIN)</span>.
            </AlertDescription>
          </Alert>

          {eligibleMembers.length === 0 ? (
            <p className="rounded-md border border-dashed border-border bg-muted/40 p-4 text-center text-xs text-muted-foreground">
              Belum ada anggota aktif lain di workspace ini yang dapat menerima
              transfer kepemilikan.
            </p>
          ) : (
            <>
              <FormFieldWrapper
                id="transfer-target-user"
                label="Pilih Pemilik Baru"
                required
                hint="Hanya anggota aktif yang terdaftar di workspace ini yang dapat dipilih."
              >
                <Select
                  value={targetUserId}
                  onValueChange={setTargetUserId}
                  disabled={isSubmitting}
                >
                  <SelectTrigger id="transfer-target-user">
                    <SelectValue placeholder="Pilih anggota" />
                  </SelectTrigger>
                  <SelectContent>
                    {eligibleMembers.map((m) => (
                      <SelectItem key={m.user_id} value={m.user_id}>
                        {m.user?.name ?? m.user_id} —{" "}
                        {WORKSPACE_ROLE_META[m.role].label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </FormFieldWrapper>

              <div className="flex items-start gap-2.5 rounded-md border border-border bg-muted/30 p-3">
                <Checkbox
                  id="confirm-transfer-ownership"
                  checked={confirmed}
                  onCheckedChange={(checked) => setConfirmed(checked === true)}
                  disabled={isSubmitting}
                />
                <Label
                  htmlFor="confirm-transfer-ownership"
                  className="cursor-pointer text-xs font-normal leading-relaxed text-foreground"
                >
                  Saya memahami bahwa kepemilikan workspace{" "}
                  <span className="font-semibold">{workspaceName}</span> akan
                  berpindah ke{" "}
                  <span className="font-semibold">
                    {selectedMember?.user?.name ?? "anggota terpilih"}
                  </span>{" "}
                  dan peran saya berubah menjadi Administrator (ADMIN).
                </Label>
              </div>
            </>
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
            variant="destructive"
            disabled={
              isSubmitting ||
              eligibleMembers.length === 0 ||
              !targetUserId ||
              !confirmed
            }
            onClick={() => void handleConfirm()}
          >
            {isSubmitting ? (
              <>
                <Loader2 className="h-4 w-4 animate-spin" />
                <span>Memproses Transfer...</span>
              </>
            ) : (
              <>
                <Crown className="h-4 w-4" />
                <span>Transfer Kepemilikan</span>
              </>
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
