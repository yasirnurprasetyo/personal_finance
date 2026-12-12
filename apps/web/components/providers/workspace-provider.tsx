"use client";

import * as React from "react";
import { useRouter } from "next/navigation";
import { useAuth } from "@/components/providers/auth-provider";
import {
  ApiError,
  createWorkspaceRequest,
  deleteWorkspaceRequest,
  getCurrentWorkspaceRequest,
  listWorkspacesRequest,
  setApiActiveWorkspaceId,
  transferWorkspaceOwnershipRequest,
  updateWorkspaceRequest,
} from "@/lib/api-client";
import type {
  CreateWorkspacePayload,
  UpdateWorkspacePayload,
  Workspace,
} from "@/types/workspace";

const WORKSPACE_HINT_PREFIX = "pf_current_workspace_";

function getWorkspaceHintKey(userId: string): string {
  return `${WORKSPACE_HINT_PREFIX}${userId}`;
}

function readWorkspaceHint(userId: string): string | null {
  if (typeof window === "undefined") {
    return null;
  }
  return window.localStorage.getItem(getWorkspaceHintKey(userId));
}

function writeWorkspaceHint(userId: string, workspaceId: string | null): void {
  if (typeof window === "undefined") {
    return;
  }
  const key = getWorkspaceHintKey(userId);
  if (workspaceId) {
    window.localStorage.setItem(key, workspaceId);
  } else {
    window.localStorage.removeItem(key);
  }
}

interface WorkspaceContextValue {
  workspaces: Workspace[];
  currentWorkspace: Workspace | null;
  isLoading: boolean;
  isSwitching: boolean;
  error: string | null;
  /** Naik setiap kali workspace aktif berubah agar query/data terikat workspace di-refresh */
  workspaceVersion: number;
  refreshWorkspaces: () => Promise<void>;
  switchWorkspace: (workspaceId: string) => Promise<Workspace>;
  createWorkspace: (payload: CreateWorkspacePayload) => Promise<Workspace>;
  updateWorkspace: (
    workspaceId: string,
    payload: UpdateWorkspacePayload,
  ) => Promise<Workspace>;
  deleteWorkspace: (workspaceId: string) => Promise<void>;
  transferOwnership: (
    workspaceId: string,
    targetUserId: string,
  ) => Promise<Workspace>;
}

const WorkspaceContext = React.createContext<WorkspaceContextValue | undefined>(
  undefined,
);

export function WorkspaceProvider({
  children,
}: {
  children: React.ReactNode;
}) {
  const { user, status } = useAuth();
  const router = useRouter();

  const [workspaces, setWorkspaces] = React.useState<Workspace[]>([]);
  const [currentWorkspace, setCurrentWorkspace] =
    React.useState<Workspace | null>(null);
  const [isLoading, setIsLoading] = React.useState(false);
  const [isSwitching, setIsSwitching] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);
  const [workspaceVersion, setWorkspaceVersion] = React.useState(0);

  const loadWorkspaces = React.useCallback(async () => {
    if (status !== "authenticated" || !user) {
      setWorkspaces([]);
      setCurrentWorkspace(null);
      setApiActiveWorkspaceId(null);
      setError(null);
      setIsLoading(false);
      return;
    }

    setIsLoading(true);
    setError(null);

    try {
      const hintId = readWorkspaceHint(user.id);
      const listPromise = listWorkspacesRequest();

      let currentResponse;
      try {
        currentResponse = await getCurrentWorkspaceRequest(hintId);
      } catch (err) {
        if (err instanceof ApiError && err.status === 403 && hintId) {
          writeWorkspaceHint(user.id, null);
          currentResponse = await getCurrentWorkspaceRequest(null);
        } else {
          throw err;
        }
      }

      const listResponse = await listPromise;
      const resolvedWorkspace = currentResponse.workspace;

      setWorkspaces(listResponse.workspaces);
      setCurrentWorkspace(resolvedWorkspace);
      setApiActiveWorkspaceId(resolvedWorkspace?.id ?? null);
      writeWorkspaceHint(user.id, resolvedWorkspace?.id ?? null);
    } catch (err) {
      const message =
        err instanceof ApiError
          ? err.message
          : "Gagal memuat daftar workspace.";
      setError(message);
    } finally {
      setIsLoading(false);
    }
  }, [status, user]);

  React.useEffect(() => {
    void loadWorkspaces();
  }, [loadWorkspaces]);

  const switchWorkspace = React.useCallback(
    async (workspaceId: string): Promise<Workspace> => {
      if (!user) {
        throw new Error("Pengguna belum terautentikasi.");
      }

      setIsSwitching(true);
      setError(null);

      try {
        const response = await getCurrentWorkspaceRequest(workspaceId);
        if (!response.workspace) {
          throw new Error("Workspace tidak ditemukan atau tidak tersedia.");
        }

        const nextWorkspace = response.workspace;
        setCurrentWorkspace(nextWorkspace);
        setApiActiveWorkspaceId(nextWorkspace.id);
        writeWorkspaceHint(user.id, nextWorkspace.id);
        setWorkspaceVersion((prev) => prev + 1);
        router.refresh();
        return nextWorkspace;
      } catch (err) {
        const message =
          err instanceof ApiError
            ? err.message
            : "Gagal mengganti workspace aktif.";
        setError(message);
        throw err;
      } finally {
        setIsSwitching(false);
      }
    },
    [user, router],
  );

  const createWorkspace = React.useCallback(
    async (payload: CreateWorkspacePayload): Promise<Workspace> => {
      if (!user) {
        throw new Error("Pengguna belum terautentikasi.");
      }

      const response = await createWorkspaceRequest(payload);
      const created = response.workspace;

      setWorkspaces((prev) => [created, ...prev]);
      setCurrentWorkspace(created);
      setApiActiveWorkspaceId(created.id);
      writeWorkspaceHint(user.id, created.id);
      setWorkspaceVersion((prev) => prev + 1);
      router.refresh();
      return created;
    },
    [user, router],
  );

  const updateWorkspace = React.useCallback(
    async (
      workspaceId: string,
      payload: UpdateWorkspacePayload,
    ): Promise<Workspace> => {
      const response = await updateWorkspaceRequest(workspaceId, payload);
      const updated = response.workspace;

      setWorkspaces((prev) =>
        prev.map((item) => (item.id === workspaceId ? updated : item)),
      );
      setCurrentWorkspace((prev) =>
        prev?.id === workspaceId ? updated : prev,
      );
      router.refresh();
      return updated;
    },
    [router],
  );

  const deleteWorkspace = React.useCallback(
    async (workspaceId: string): Promise<void> => {
      if (!user) {
        throw new Error("Pengguna belum terautentikasi.");
      }

      await deleteWorkspaceRequest(workspaceId);

      const wasActive = currentWorkspace?.id === workspaceId;
      if (wasActive) {
        writeWorkspaceHint(user.id, null);
        setApiActiveWorkspaceId(null);
      }

      await loadWorkspaces();
      if (wasActive) {
        setWorkspaceVersion((prev) => prev + 1);
      }
      router.refresh();
    },
    [user, currentWorkspace?.id, loadWorkspaces, router],
  );

  const transferOwnership = React.useCallback(
    async (
      workspaceId: string,
      targetUserId: string,
    ): Promise<Workspace> => {
      const response = await transferWorkspaceOwnershipRequest(workspaceId, {
        target_user_id: targetUserId,
      });
      const updated = response.workspace;

      setWorkspaces((prev) =>
        prev.map((item) => (item.id === workspaceId ? updated : item)),
      );
      setCurrentWorkspace((prev) =>
        prev?.id === workspaceId ? updated : prev,
      );
      setWorkspaceVersion((prev) => prev + 1);
      router.refresh();
      return updated;
    },
    [router],
  );

  const value = React.useMemo<WorkspaceContextValue>(
    () => ({
      workspaces,
      currentWorkspace,
      isLoading,
      isSwitching,
      error,
      workspaceVersion,
      refreshWorkspaces: loadWorkspaces,
      switchWorkspace,
      createWorkspace,
      updateWorkspace,
      deleteWorkspace,
      transferOwnership,
    }),
    [
      workspaces,
      currentWorkspace,
      isLoading,
      isSwitching,
      error,
      workspaceVersion,
      loadWorkspaces,
      switchWorkspace,
      createWorkspace,
      updateWorkspace,
      deleteWorkspace,
      transferOwnership,
    ],
  );

  return (
    <WorkspaceContext.Provider value={value}>
      {children}
    </WorkspaceContext.Provider>
  );
}

export function useWorkspace(): WorkspaceContextValue {
  const context = React.useContext(WorkspaceContext);
  if (!context) {
    throw new Error("useWorkspace harus digunakan di dalam WorkspaceProvider");
  }
  return context;
}
