import { env } from "@/lib/env";
import type { ApiHealthResponse } from "@/types/health";

export async function fetchApiHealth(): Promise<ApiHealthResponse> {
  const response = await fetch(`${env.apiUrl}/api/health`, {
    method: "GET",
    headers: {
      Accept: "application/json",
    },
    credentials: "include",
    cache: "no-store",
  });

  if (!response.ok) {
    throw new Error(`Permintaan gagal dengan status ${response.status}`);
  }

  return (await response.json()) as ApiHealthResponse;
}
