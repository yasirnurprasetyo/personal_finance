export type WorkspaceType = "PERSONAL" | "FAMILY" | "SHARED";

export type WorkspaceRole = "OWNER" | "ADMIN" | "MEMBER" | "VIEWER";

export interface WorkspaceOwner {
  id: string;
  name: string;
}

export interface Workspace {
  id: string;
  name: string;
  type: WorkspaceType;
  type_label: string;
  description: string | null;
  owner_id: string;
  owner?: WorkspaceOwner;
  is_owner: boolean;
  current_user_role: WorkspaceRole | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface WorkspaceMemberUser {
  id: string;
  name: string;
  email: string;
}

export interface WorkspaceMember {
  id: string;
  workspace_id: string;
  user_id: string;
  role: WorkspaceRole;
  role_label: string;
  joined_at: string | null;
  user?: WorkspaceMemberUser;
  created_at: string | null;
  updated_at: string | null;
}

export interface CreateWorkspacePayload {
  name: string;
  type: WorkspaceType;
  description?: string | null;
}

export interface UpdateWorkspacePayload {
  name?: string;
  type?: WorkspaceType;
  description?: string | null;
}

export interface WorkspaceListResponse {
  workspaces: Workspace[];
}

export interface WorkspaceResponse {
  message?: string;
  workspace: Workspace;
}

export interface CurrentWorkspaceResponse {
  workspace: Workspace | null;
}

export interface WorkspaceMemberListResponse {
  members: WorkspaceMember[];
}

export interface WorkspaceMemberResponse {
  message?: string;
  member: WorkspaceMember;
}

export interface UpdateWorkspaceMemberRolePayload {
  role: WorkspaceRole;
}

export interface TransferOwnershipPayload {
  target_user_id: string;
}
