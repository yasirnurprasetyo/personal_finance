import { env } from "@/lib/env";
import type {
  AuthenticatedUserResponse,
  AuthResponse,
  AuthUser,
  LoginPayload,
  RegisterPayload,
} from "@/types/auth";
import type { ApiHealthResponse } from "@/types/health";
import type {
  AccountListResponse,
  AccountPayload,
  AccountResponse,
  CashBankListResponse,
  CashBankPayload,
  CashBankResponse,
  CategoryListResponse,
  CategoryPayload,
  CategoryResponse,
  ListAccountsParams,
  ListCashBankParams,
  ListCategoriesParams,
  ListPaymentMethodsParams,
  ListRelatedPartiesParams,
  PaymentMethodListResponse,
  PaymentMethodPayload,
  PaymentMethodResponse,
  RelatedPartyListResponse,
  RelatedPartyPayload,
  RelatedPartyResponse,
} from "@/types/master-data";
import type {
  IncomeExpenseTransactionPayload,
  JournalListResponse,
  JournalPayload,
  JournalResponse,
  ListJournalsParams,
  ListTransactionsParams,
  ListUnifiedTransactionsParams,
  TransactionListResponse,
  TransactionResponse,
  TransferTransactionPayload,
  UnifiedTransactionListResponse,
  UpdateTransactionPayload,
} from "@/types/transaction";
import type {
  CreateWorkspacePayload,
  CurrentWorkspaceResponse,
  TransferOwnershipPayload,
  UpdateWorkspaceMemberRolePayload,
  UpdateWorkspacePayload,
  WorkspaceListResponse,
  WorkspaceMemberListResponse,
  WorkspaceMemberResponse,
  WorkspaceResponse,
} from "@/types/workspace";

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
  workspaceId?: string | null;
  idempotencyKey?: string;
}

export function generateIdempotencyKey(): string {
  if (
    typeof crypto !== "undefined" &&
    typeof crypto.randomUUID === "function"
  ) {
    return crypto.randomUUID();
  }
  return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

let activeWorkspaceHeaderId: string | null = null;

export function setApiActiveWorkspaceId(workspaceId: string | null): void {
  activeWorkspaceHeaderId = workspaceId;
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
  const {
    body,
    headers,
    method = "GET",
    requiresCsrf = false,
    workspaceId,
    idempotencyKey,
    ...rest
  } = options;

  const isMutating = ["POST", "PUT", "PATCH", "DELETE"].includes(
    method.toUpperCase(),
  );

  if (requiresCsrf && isMutating && !getXsrfTokenFromCookie()) {
    await getCsrfCookie();
  }

  const effectiveWorkspaceId =
    workspaceId !== undefined ? workspaceId : activeWorkspaceHeaderId;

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
        ...(effectiveWorkspaceId
          ? { "X-Workspace-Id": effectiveWorkspaceId }
          : {}),
        ...(idempotencyKey ? { "Idempotency-Key": idempotencyKey } : {}),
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

export async function listWorkspacesRequest(): Promise<WorkspaceListResponse> {
  return apiRequest<WorkspaceListResponse>("/api/workspaces");
}

export async function createWorkspaceRequest(
  payload: CreateWorkspacePayload,
): Promise<WorkspaceResponse> {
  return apiRequest<WorkspaceResponse>("/api/workspaces", {
    method: "POST",
    body: payload,
    requiresCsrf: true,
  });
}

export async function getWorkspaceRequest(
  workspaceId: string,
): Promise<WorkspaceResponse> {
  return apiRequest<WorkspaceResponse>(`/api/workspaces/${workspaceId}`);
}

export async function updateWorkspaceRequest(
  workspaceId: string,
  payload: UpdateWorkspacePayload,
): Promise<WorkspaceResponse> {
  return apiRequest<WorkspaceResponse>(`/api/workspaces/${workspaceId}`, {
    method: "PATCH",
    body: payload,
    requiresCsrf: true,
  });
}

export async function deleteWorkspaceRequest(
  workspaceId: string,
): Promise<{ message: string }> {
  return apiRequest<{ message: string }>(`/api/workspaces/${workspaceId}`, {
    method: "DELETE",
    requiresCsrf: true,
  });
}

export async function getCurrentWorkspaceRequest(
  workspaceIdHint?: string | null,
): Promise<CurrentWorkspaceResponse> {
  return apiRequest<CurrentWorkspaceResponse>("/api/workspaces/current", {
    workspaceId: workspaceIdHint ?? null,
  });
}

export async function listWorkspaceMembersRequest(
  workspaceId: string,
  signal?: AbortSignal,
): Promise<WorkspaceMemberListResponse> {
  return apiRequest<WorkspaceMemberListResponse>(
    `/api/workspaces/${workspaceId}/members`,
    {
      workspaceId,
      signal,
    },
  );
}

export async function updateWorkspaceMemberRoleRequest(
  workspaceId: string,
  memberId: string,
  payload: UpdateWorkspaceMemberRolePayload,
): Promise<WorkspaceMemberResponse> {
  return apiRequest<WorkspaceMemberResponse>(
    `/api/workspaces/${workspaceId}/members/${memberId}`,
    {
      method: "PATCH",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function removeWorkspaceMemberRequest(
  workspaceId: string,
  memberId: string,
): Promise<{ message: string }> {
  return apiRequest<{ message: string }>(
    `/api/workspaces/${workspaceId}/members/${memberId}`,
    {
      method: "DELETE",
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function transferWorkspaceOwnershipRequest(
  workspaceId: string,
  payload: TransferOwnershipPayload,
): Promise<WorkspaceResponse> {
  return apiRequest<WorkspaceResponse>(
    `/api/workspaces/${workspaceId}/transfer-ownership`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

function buildQueryString(
  params: Record<string, string | number | boolean | null | undefined>,
): string {
  const searchParams = new URLSearchParams();
  Object.entries(params).forEach(([key, value]) => {
    if (value === undefined || value === null || value === "") {
      return;
    }
    searchParams.set(key, String(value));
  });
  const query = searchParams.toString();
  return query ? `?${query}` : "";
}

// --- Phase 5A: Chart of Accounts (COA) ---

export async function listAccountsRequest(
  workspaceId: string,
  params: ListAccountsParams = {},
  signal?: AbortSignal,
): Promise<AccountListResponse> {
  const query = buildQueryString({
    search: params.search,
    account_type: params.account_type,
    is_active: params.is_active,
    parent_id: params.parent_id,
    root_only: params.root_only,
    tree: params.tree,
    page: params.page,
    per_page: params.per_page,
  });

  return apiRequest<AccountListResponse>(
    `/api/workspaces/${workspaceId}/accounts${query}`,
    {
      workspaceId,
      signal,
    },
  );
}

export async function getAccountRequest(
  workspaceId: string,
  accountId: string,
): Promise<AccountResponse> {
  return apiRequest<AccountResponse>(
    `/api/workspaces/${workspaceId}/accounts/${accountId}`,
    {
      workspaceId,
    },
  );
}

export async function createAccountRequest(
  workspaceId: string,
  payload: AccountPayload,
): Promise<AccountResponse> {
  return apiRequest<AccountResponse>(
    `/api/workspaces/${workspaceId}/accounts`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function updateAccountRequest(
  workspaceId: string,
  accountId: string,
  payload: Partial<AccountPayload>,
): Promise<AccountResponse> {
  return apiRequest<AccountResponse>(
    `/api/workspaces/${workspaceId}/accounts/${accountId}`,
    {
      method: "PUT",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function deleteAccountRequest(
  workspaceId: string,
  accountId: string,
): Promise<{ message: string }> {
  return apiRequest<{ message: string }>(
    `/api/workspaces/${workspaceId}/accounts/${accountId}`,
    {
      method: "DELETE",
      requiresCsrf: true,
      workspaceId,
    },
  );
}

// --- Phase 5A: Categories ---

export async function listCategoriesRequest(
  workspaceId: string,
  params: ListCategoriesParams = {},
  signal?: AbortSignal,
): Promise<CategoryListResponse> {
  const query = buildQueryString({
    search: params.search,
    type: params.type,
    is_active: params.is_active,
    parent_id: params.parent_id,
    root_only: params.root_only,
    tree: params.tree,
    page: params.page,
    per_page: params.per_page,
  });

  return apiRequest<CategoryListResponse>(
    `/api/workspaces/${workspaceId}/categories${query}`,
    {
      workspaceId,
      signal,
    },
  );
}

export async function getCategoryRequest(
  workspaceId: string,
  categoryId: string,
): Promise<CategoryResponse> {
  return apiRequest<CategoryResponse>(
    `/api/workspaces/${workspaceId}/categories/${categoryId}`,
    {
      workspaceId,
    },
  );
}

export async function createCategoryRequest(
  workspaceId: string,
  payload: CategoryPayload,
): Promise<CategoryResponse> {
  return apiRequest<CategoryResponse>(
    `/api/workspaces/${workspaceId}/categories`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function updateCategoryRequest(
  workspaceId: string,
  categoryId: string,
  payload: Partial<CategoryPayload>,
): Promise<CategoryResponse> {
  return apiRequest<CategoryResponse>(
    `/api/workspaces/${workspaceId}/categories/${categoryId}`,
    {
      method: "PUT",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function deleteCategoryRequest(
  workspaceId: string,
  categoryId: string,
): Promise<{ message: string }> {
  return apiRequest<{ message: string }>(
    `/api/workspaces/${workspaceId}/categories/${categoryId}`,
    {
      method: "DELETE",
      requiresCsrf: true,
      workspaceId,
    },
  );
}

// --- Phase 5B: Cash & Bank ---

export async function listCashBankAccountsRequest(
  workspaceId: string,
  params: ListCashBankParams = {},
  signal?: AbortSignal,
): Promise<CashBankListResponse> {
  const query = buildQueryString({
    search: params.search,
    account_type: params.account_type,
    is_active: params.is_active,
    page: params.page,
    per_page: params.per_page,
  });

  return apiRequest<CashBankListResponse>(
    `/api/workspaces/${workspaceId}/cash-bank${query}`,
    {
      workspaceId,
      signal,
    },
  );
}

export async function getCashBankAccountRequest(
  workspaceId: string,
  accountId: string,
): Promise<CashBankResponse> {
  return apiRequest<CashBankResponse>(
    `/api/workspaces/${workspaceId}/cash-bank/${accountId}`,
    {
      workspaceId,
    },
  );
}

export async function createCashBankAccountRequest(
  workspaceId: string,
  payload: CashBankPayload,
): Promise<CashBankResponse> {
  return apiRequest<CashBankResponse>(
    `/api/workspaces/${workspaceId}/cash-bank`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function updateCashBankAccountRequest(
  workspaceId: string,
  accountId: string,
  payload: Partial<CashBankPayload>,
): Promise<CashBankResponse> {
  return apiRequest<CashBankResponse>(
    `/api/workspaces/${workspaceId}/cash-bank/${accountId}`,
    {
      method: "PUT",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function deleteCashBankAccountRequest(
  workspaceId: string,
  accountId: string,
): Promise<{ message: string }> {
  return apiRequest<{ message: string }>(
    `/api/workspaces/${workspaceId}/cash-bank/${accountId}`,
    {
      method: "DELETE",
      requiresCsrf: true,
      workspaceId,
    },
  );
}

// --- Phase 5B: Related Parties ---

export async function listRelatedPartiesRequest(
  workspaceId: string,
  params: ListRelatedPartiesParams = {},
  signal?: AbortSignal,
): Promise<RelatedPartyListResponse> {
  const query = buildQueryString({
    search: params.search,
    party_type: params.party_type,
    is_active: params.is_active,
    page: params.page,
    per_page: params.per_page,
  });

  return apiRequest<RelatedPartyListResponse>(
    `/api/workspaces/${workspaceId}/parties${query}`,
    {
      workspaceId,
      signal,
    },
  );
}

export async function getRelatedPartyRequest(
  workspaceId: string,
  partyId: string,
): Promise<RelatedPartyResponse> {
  return apiRequest<RelatedPartyResponse>(
    `/api/workspaces/${workspaceId}/parties/${partyId}`,
    {
      workspaceId,
    },
  );
}

export async function createRelatedPartyRequest(
  workspaceId: string,
  payload: RelatedPartyPayload,
): Promise<RelatedPartyResponse> {
  return apiRequest<RelatedPartyResponse>(
    `/api/workspaces/${workspaceId}/parties`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function updateRelatedPartyRequest(
  workspaceId: string,
  partyId: string,
  payload: Partial<RelatedPartyPayload>,
): Promise<RelatedPartyResponse> {
  return apiRequest<RelatedPartyResponse>(
    `/api/workspaces/${workspaceId}/parties/${partyId}`,
    {
      method: "PUT",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function deleteRelatedPartyRequest(
  workspaceId: string,
  partyId: string,
): Promise<{ message: string }> {
  return apiRequest<{ message: string }>(
    `/api/workspaces/${workspaceId}/parties/${partyId}`,
    {
      method: "DELETE",
      requiresCsrf: true,
      workspaceId,
    },
  );
}

// --- Phase 5B: Payment Methods ---

export async function listPaymentMethodsRequest(
  workspaceId: string,
  params: ListPaymentMethodsParams = {},
  signal?: AbortSignal,
): Promise<PaymentMethodListResponse> {
  const query = buildQueryString({
    search: params.search,
    method_type: params.method_type,
    is_active: params.is_active,
    page: params.page,
    per_page: params.per_page,
  });

  return apiRequest<PaymentMethodListResponse>(
    `/api/workspaces/${workspaceId}/payment-methods${query}`,
    {
      workspaceId,
      signal,
    },
  );
}

export async function getPaymentMethodRequest(
  workspaceId: string,
  methodId: string,
): Promise<PaymentMethodResponse> {
  return apiRequest<PaymentMethodResponse>(
    `/api/workspaces/${workspaceId}/payment-methods/${methodId}`,
    {
      workspaceId,
    },
  );
}

export async function createPaymentMethodRequest(
  workspaceId: string,
  payload: PaymentMethodPayload,
): Promise<PaymentMethodResponse> {
  return apiRequest<PaymentMethodResponse>(
    `/api/workspaces/${workspaceId}/payment-methods`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function updatePaymentMethodRequest(
  workspaceId: string,
  methodId: string,
  payload: Partial<PaymentMethodPayload>,
): Promise<PaymentMethodResponse> {
  return apiRequest<PaymentMethodResponse>(
    `/api/workspaces/${workspaceId}/payment-methods/${methodId}`,
    {
      method: "PUT",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function deletePaymentMethodRequest(
  workspaceId: string,
  methodId: string,
): Promise<{ message: string }> {
  return apiRequest<{ message: string }>(
    `/api/workspaces/${workspaceId}/payment-methods/${methodId}`,
    {
      method: "DELETE",
      requiresCsrf: true,
      workspaceId,
    },
  );
}

// --- Phase 7A & 7C: Financial Transactions ---

export async function listTransactionsRequest(
  workspaceId: string,
  params: ListUnifiedTransactionsParams = {},
  signal?: AbortSignal,
): Promise<UnifiedTransactionListResponse> {
  const query = buildQueryString({
    search: params.search,
    type: params.type,
    status: params.status,
    date_from: params.date_from,
    date_to: params.date_to,
    min_amount: params.min_amount,
    max_amount: params.max_amount,
    category_id: params.category_id,
    cash_bank_account_id: params.cash_bank_account_id,
    related_party_id: params.related_party_id,
    created_by: params.created_by,
    sort_by: params.sort_by,
    sort_direction: params.sort_direction,
    page: params.page,
    per_page: params.per_page,
  });

  return apiRequest<UnifiedTransactionListResponse>(
    `/api/workspaces/${workspaceId}/transactions${query}`,
    { workspaceId, signal },
  );
}

function buildTransactionListQuery(params: ListTransactionsParams): string {
  return buildQueryString({
    search: params.search,
    status: params.status,
    date_from: params.date_from,
    date_to: params.date_to,
    sort_by: params.sort_by,
    sort_direction: params.sort_direction,
    page: params.page,
    per_page: params.per_page,
  });
}

export async function listIncomeTransactionsRequest(
  workspaceId: string,
  params: ListTransactionsParams = {},
  signal?: AbortSignal,
): Promise<TransactionListResponse> {
  return apiRequest<TransactionListResponse>(
    `/api/workspaces/${workspaceId}/transactions/income${buildTransactionListQuery(params)}`,
    { workspaceId, signal },
  );
}

export async function createIncomeTransactionRequest(
  workspaceId: string,
  payload: IncomeExpenseTransactionPayload,
): Promise<TransactionResponse> {
  return apiRequest<TransactionResponse>(
    `/api/workspaces/${workspaceId}/transactions/income`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function listExpenseTransactionsRequest(
  workspaceId: string,
  params: ListTransactionsParams = {},
  signal?: AbortSignal,
): Promise<TransactionListResponse> {
  return apiRequest<TransactionListResponse>(
    `/api/workspaces/${workspaceId}/transactions/expense${buildTransactionListQuery(params)}`,
    { workspaceId, signal },
  );
}

export async function createExpenseTransactionRequest(
  workspaceId: string,
  payload: IncomeExpenseTransactionPayload,
): Promise<TransactionResponse> {
  return apiRequest<TransactionResponse>(
    `/api/workspaces/${workspaceId}/transactions/expense`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function listTransferTransactionsRequest(
  workspaceId: string,
  params: ListTransactionsParams = {},
  signal?: AbortSignal,
): Promise<TransactionListResponse> {
  return apiRequest<TransactionListResponse>(
    `/api/workspaces/${workspaceId}/transactions/transfer${buildTransactionListQuery(params)}`,
    { workspaceId, signal },
  );
}

export async function createTransferTransactionRequest(
  workspaceId: string,
  payload: TransferTransactionPayload,
): Promise<TransactionResponse> {
  return apiRequest<TransactionResponse>(
    `/api/workspaces/${workspaceId}/transactions/transfer`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function getTransactionRequest(
  workspaceId: string,
  transactionId: string,
  signal?: AbortSignal,
): Promise<TransactionResponse> {
  return apiRequest<TransactionResponse>(
    `/api/workspaces/${workspaceId}/transactions/${transactionId}`,
    { workspaceId, signal },
  );
}

export async function updateTransactionRequest(
  workspaceId: string,
  transactionId: string,
  payload: UpdateTransactionPayload,
): Promise<TransactionResponse> {
  return apiRequest<TransactionResponse>(
    `/api/workspaces/${workspaceId}/transactions/${transactionId}`,
    {
      method: "PUT",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function deleteTransactionRequest(
  workspaceId: string,
  transactionId: string,
): Promise<{ message: string }> {
  return apiRequest<{ message: string }>(
    `/api/workspaces/${workspaceId}/transactions/${transactionId}`,
    {
      method: "DELETE",
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function postTransactionRequest(
  workspaceId: string,
  transactionId: string,
  idempotencyKey?: string,
): Promise<TransactionResponse> {
  return apiRequest<TransactionResponse>(
    `/api/workspaces/${workspaceId}/transactions/${transactionId}/post`,
    {
      method: "POST",
      body: {},
      requiresCsrf: true,
      workspaceId,
      idempotencyKey,
    },
  );
}

// --- Phase 6A & 6B: General Journals ---

export async function listJournalsRequest(
  workspaceId: string,
  params: ListJournalsParams = {},
  signal?: AbortSignal,
): Promise<JournalListResponse> {
  const query = buildQueryString({
    search: params.search,
    status: params.status,
    date_from: params.date_from,
    date_to: params.date_to,
    sort_by: params.sort_by,
    sort_direction: params.sort_direction,
    page: params.page,
    per_page: params.per_page,
  });

  return apiRequest<JournalListResponse>(
    `/api/workspaces/${workspaceId}/journals${query}`,
    { workspaceId, signal },
  );
}

export async function getJournalRequest(
  workspaceId: string,
  journalId: string,
  signal?: AbortSignal,
): Promise<JournalResponse> {
  return apiRequest<JournalResponse>(
    `/api/workspaces/${workspaceId}/journals/${journalId}`,
    { workspaceId, signal },
  );
}

export async function createJournalRequest(
  workspaceId: string,
  payload: JournalPayload,
): Promise<JournalResponse> {
  return apiRequest<JournalResponse>(
    `/api/workspaces/${workspaceId}/journals`,
    {
      method: "POST",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function updateJournalRequest(
  workspaceId: string,
  journalId: string,
  payload: Partial<JournalPayload>,
): Promise<JournalResponse> {
  return apiRequest<JournalResponse>(
    `/api/workspaces/${workspaceId}/journals/${journalId}`,
    {
      method: "PUT",
      body: payload,
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function deleteJournalRequest(
  workspaceId: string,
  journalId: string,
): Promise<{ message: string }> {
  return apiRequest<{ message: string }>(
    `/api/workspaces/${workspaceId}/journals/${journalId}`,
    {
      method: "DELETE",
      requiresCsrf: true,
      workspaceId,
    },
  );
}

export async function postJournalRequest(
  workspaceId: string,
  journalId: string,
  idempotencyKey?: string,
): Promise<JournalResponse> {
  return apiRequest<JournalResponse>(
    `/api/workspaces/${workspaceId}/journals/${journalId}/post`,
    {
      method: "POST",
      body: {},
      requiresCsrf: true,
      workspaceId,
      idempotencyKey,
    },
  );
}
