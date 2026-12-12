import { env } from "@/lib/env";
import type {
  AuthenticatedUserResponse,
  AuthResponse,
  AuthUser,
  LoginPayload,
  RegisterPayload,
} from "@/types/auth";
import type { ApiHealthResponse } from "@/types/health";

export class ApiError extends Error {
  public readonly status: number;
  public readonly errors: Record<string, string[]>;

  constructor(
    status: number,
    message: string,
    errors: Record<string, string[]> = {},
  ) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.errors = errors;
  }
}

function getXsrfTokenFromCookie(): string | null {
  if (typeof document === "undefined") {
    return null;
  }

  const cookieEntry = document.cookie
    .split("; ")
    .find((row) => row.startsWith("XSRF-TOKEN="));

  if (!cookieEntry) {
    return null;
  }

  const rawValue = cookieEntry.slice("XSRF-TOKEN=".length);
  try {
    return decodeURIComponent(rawValue);
  } catch {
    return rawValue;
  }
}

export async function getCsrfCookie(): Promise<void> {
  const response = await fetch(`${env.apiUrl}/sanctum/csrf-cookie`, {
    method: "GET",
    headers: {
      Accept: "application/json",
    },
    credentials: "include",
    cache: "no-store",
  });

  if (!response.ok) {
    throw new ApiError(
      response.status,
      "Gagal menyiapkan perlindungan CSRF dari server.",
    );
  }
}

interface RequestOptions extends Omit<RequestInit, "body"> {
  body?: unknown;
  requiresCsrf?: boolean;
}

async function parseErrorResponse(response: Response): Promise<ApiError> {
  let message = "Terjadi kesalahan pada permintaan server.";
  let errors: Record<string, string[]> = {};

  try {
    const data = (await response.json()) as {
      message?: string;
      errors?: Record<string, string[]>;
    };
    if (typeof data.message === "string" && data.message.trim() !== "") {
      message = data.message;
    }
    if (data.errors && typeof data.errors === "object") {
      errors = data.errors;
    }
  } catch {
    // Gunakan pesan default jika body bukan JSON
  }

  return new ApiError(response.status, message, errors);
}

export async function apiRequest<T>(
  path: string,
  options: RequestOptions = {},
): Promise<T> {
  const { body, headers, method = "GET", requiresCsrf = false, ...rest } =
    options;

  const isMutating = ["POST", "PUT", "PATCH", "DELETE"].includes(
    method.toUpperCase(),
  );

  if (requiresCsrf && isMutating && !getXsrfTokenFromCookie()) {
    await getCsrfCookie();
  }

  const executeFetch = async (): Promise<Response> => {
    const xsrfToken = isMutating ? getXsrfTokenFromCookie() : null;

    return fetch(`${env.apiUrl}${path}`, {
      method,
      credentials: "include",
      cache: "no-store",
      headers: {
        Accept: "application/json",
        ...(body !== undefined ? { "Content-Type": "application/json" } : {}),
        ...(xsrfToken ? { "X-XSRF-TOKEN": xsrfToken } : {}),
        ...headers,
      },
      body: body !== undefined ? JSON.stringify(body) : undefined,
      ...rest,
    });
  };

  let response = await executeFetch();

  if (response.status === 419 && isMutating) {
    await getCsrfCookie();
    response = await executeFetch();
  }

  if (!response.ok) {
    throw await parseErrorResponse(response);
  }

  if (response.status === 204) {
    return undefined as T;
  }

  return (await response.json()) as T;
}

export async function fetchApiHealth(): Promise<ApiHealthResponse> {
  return apiRequest<ApiHealthResponse>("/api/health");
}

export async function loginRequest(
  payload: LoginPayload,
): Promise<AuthResponse> {
  await getCsrfCookie();
  return apiRequest<AuthResponse>("/api/login", {
    method: "POST",
    body: payload,
    requiresCsrf: true,
  });
}

export async function registerRequest(
  payload: RegisterPayload,
): Promise<AuthResponse> {
  await getCsrfCookie();
  return apiRequest<AuthResponse>("/api/register", {
    method: "POST",
    body: payload,
    requiresCsrf: true,
  });
}

export async function logoutRequest(): Promise<{ message: string }> {
  return apiRequest<{ message: string }>("/api/logout", {
    method: "POST",
    requiresCsrf: true,
  });
}

export async function fetchAuthenticatedUser(): Promise<AuthUser> {
  const data = await apiRequest<AuthenticatedUserResponse>("/api/user");
  return data.user;
}
