"use client";

import * as React from "react";
import { useAuth } from "@/components/providers/auth-provider";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { ApiError } from "@/lib/api-client";

interface UseWorkspaceQueryOptions<TData> {
  fetcher: (workspaceId: string, signal: AbortSignal) => Promise<TData>;
  enabled?: boolean;
  defaultErrorMessage?: string;
}

interface UseWorkspaceQueryResult<TData> {
  data: TData | null;
  isLoading: boolean;
  error: string | null;
  errorStatus: number | null;
  refetch: () => Promise<void>;
}

/**
 * Hook sinkronisasi data terikat workspace aktif:
 * - Selalu mengosongkan state saat workspace berubah agar data workspace sebelumnya tidak pernah tampil.
 * - Membatalkan request lama (AbortController) saat berpindah workspace atau filter berubah.
 * - Menangani 401 dengan menyegarkan status autentikasi dan menampilkan pesan error Bahasa Indonesia.
 */
export function useWorkspaceQuery<TData>({
  fetcher,
  enabled = true,
  defaultErrorMessage = "Gagal memuat data dari server.",
}: UseWorkspaceQueryOptions<TData>): UseWorkspaceQueryResult<TData> {
  const { currentWorkspace, workspaceVersion } = useWorkspace();
  const { refreshUser } = useAuth();

  const [data, setData] = React.useState<TData | null>(null);
  const [isLoading, setIsLoading] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);
  const [errorStatus, setErrorStatus] = React.useState<number | null>(null);

  const requestSeqRef = React.useRef(0);
  const abortRef = React.useRef<AbortController | null>(null);

  const execute = React.useCallback(async () => {
    abortRef.current?.abort();

    if (!currentWorkspace || !enabled) {
      setData(null);
      setError(null);
      setErrorStatus(null);
      setIsLoading(false);
      return;
    }

    const activeWorkspaceId = currentWorkspace.id;
    const seq = ++requestSeqRef.current;
    const controller = new AbortController();
    abortRef.current = controller;

    setIsLoading(true);
    setError(null);
    setErrorStatus(null);

    try {
      const result = await fetcher(activeWorkspaceId, controller.signal);
      if (seq !== requestSeqRef.current || controller.signal.aborted) {
        return;
      }
      setData(result);
    } catch (err) {
      if (controller.signal.aborted || seq !== requestSeqRef.current) {
        return;
      }

      if (err instanceof DOMException && err.name === "AbortError") {
        return;
      }

      if (err instanceof ApiError) {
        if (err.status === 401) {
          await refreshUser();
        }
        setError(err.message);
        setErrorStatus(err.status);
      } else {
        setError(defaultErrorMessage);
        setErrorStatus(null);
      }
      setData(null);
    } finally {
      if (seq === requestSeqRef.current && !controller.signal.aborted) {
        setIsLoading(false);
      }
    }
  }, [currentWorkspace, enabled, fetcher, defaultErrorMessage, refreshUser]);

  // Kosongkan data seketika ketika workspace aktif berubah agar tidak bocor lintas workspace.
  React.useEffect(() => {
    setData(null);
    setError(null);
    setErrorStatus(null);
  }, [currentWorkspace?.id, workspaceVersion]);

  React.useEffect(() => {
    void execute();
    return () => {
      abortRef.current?.abort();
    };
  }, [execute, workspaceVersion]);

  return {
    data,
    isLoading,
    error,
    errorStatus,
    refetch: execute,
  };
}
