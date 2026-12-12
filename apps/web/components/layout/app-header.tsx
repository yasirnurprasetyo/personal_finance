"use client";

import * as React from "react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import {
  AlertCircle,
  Bell,
  Building2,
  Check,
  ChevronDown,
  FolderKanban,
  Loader2,
  LogOut,
  Menu,
  PanelLeftClose,
  PanelLeftOpen,
  Plus,
  RefreshCw,
  Settings,
  User,
  Users,
} from "lucide-react";
import { toast } from "sonner";
import { useAuth } from "@/components/providers/auth-provider";
import { useWorkspace } from "@/components/providers/workspace-provider";
import {
  Breadcrumb,
  BreadcrumbItem,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from "@/components/ui/breadcrumb";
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
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/ui/popover";
import { Skeleton } from "@/components/ui/skeleton";
import { ThemeToggle } from "@/components/ui/theme-toggle";
import { WorkspaceFormDialog } from "@/components/workspace/workspace-form-dialog";
import { ApiError } from "@/lib/api-client";
import { findNavItemByPath, navigationGroups } from "@/lib/navigation";
import { cn } from "@/lib/utils";

interface AppHeaderProps {
  sidebarCollapsed: boolean;
  onToggleSidebarCollapse: () => void;
  onOpenMobileDrawer: () => void;
}

function getInitials(name: string | undefined): string {
  if (!name) {
    return "U";
  }
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) {
    return "U";
  }
  if (parts.length === 1) {
    return (parts[0] ?? "U").slice(0, 2).toUpperCase();
  }
  return `${parts[0]?.[0] ?? ""}${parts[parts.length - 1]?.[0] ?? ""}`.toUpperCase();
}

export function AppHeader({
  sidebarCollapsed,
  onToggleSidebarCollapse,
  onOpenMobileDrawer,
}: AppHeaderProps) {
  const pathname = usePathname();
  const router = useRouter();
  const { user, logout } = useAuth();
  const {
    workspaces,
    currentWorkspace,
    isLoading: isWorkspaceLoading,
    isSwitching: isWorkspaceSwitching,
    error: workspaceError,
    refreshWorkspaces,
    switchWorkspace,
  } = useWorkspace();

  const [isLoggingOut, setIsLoggingOut] = React.useState(false);
  const [createDialogOpen, setCreateDialogOpen] = React.useState(false);

  const activeNav = findNavItemByPath(pathname);
  const activeGroup = navigationGroups.find((group) =>
    group.items.some((item) => item.id === activeNav?.id),
  );
  const isWorkspacesRoute = pathname === "/workspaces";

  const handleLogout = async () => {
    setIsLoggingOut(true);
    try {
      await logout();
      toast.success("Anda telah keluar dari sesi.");
      router.replace("/login");
    } finally {
      setIsLoggingOut(false);
    }
  };

  const handleSwitchWorkspace = async (workspaceId: string) => {
    if (workspaceId === currentWorkspace?.id || isWorkspaceSwitching) {
      return;
    }

    try {
      const switched = await switchWorkspace(workspaceId);
      toast.success(`Workspace aktif diganti ke "${switched.name}".`);
    } catch (err) {
      const message =
        err instanceof ApiError ? err.message : "Gagal mengganti workspace.";
      toast.error(message);
    }
  };

  const displayName = user?.name ?? "Pengguna";
  const displayEmail = user?.email ?? "";
  const initials = getInitials(user?.name);

  return (
    <>
      <header className="sticky top-0 z-30 flex h-16 shrink-0 items-center justify-between gap-2 border-b border-border bg-card/95 px-4 backdrop-blur supports-[backdrop-filter]:bg-card/80 sm:px-6">
        <div className="flex min-w-0 items-center gap-2 sm:gap-3">
          <Button
            type="button"
            variant="ghost"
            size="icon"
            onClick={onOpenMobileDrawer}
            aria-label="Buka menu navigasi"
            className="lg:hidden"
          >
            <Menu className="h-5 w-5" />
          </Button>

          <Button
            type="button"
            variant="ghost"
            size="icon"
            onClick={onToggleSidebarCollapse}
            aria-label={
              sidebarCollapsed ? "Perluas sidebar" : "Perkecil sidebar"
            }
            className="hidden lg:inline-flex"
          >
            {sidebarCollapsed ? (
              <PanelLeftOpen className="h-4 w-4" />
            ) : (
              <PanelLeftClose className="h-4 w-4" />
            )}
          </Button>

          <Breadcrumb className="hidden min-w-0 sm:block">
            <BreadcrumbList className="flex-nowrap">
              <BreadcrumbItem>
                <BreadcrumbLink asChild>
                  <Link href="/dashboard">Beranda</Link>
                </BreadcrumbLink>
              </BreadcrumbItem>
              {isWorkspacesRoute ? (
                <>
                  <BreadcrumbSeparator />
                  <BreadcrumbItem>
                    <BreadcrumbPage className="truncate">
                      Workspace
                    </BreadcrumbPage>
                  </BreadcrumbItem>
                </>
              ) : (
                <>
                  {activeGroup ? (
                    <>
                      <BreadcrumbSeparator />
                      <BreadcrumbItem className="hidden md:inline-flex">
                        <span className="truncate">{activeGroup.title}</span>
                      </BreadcrumbItem>
                    </>
                  ) : null}
                  {activeNav ? (
                    <>
                      <BreadcrumbSeparator />
                      <BreadcrumbItem>
                        <BreadcrumbPage className="truncate">
                          {activeNav.label}
                        </BreadcrumbPage>
                      </BreadcrumbItem>
                    </>
                  ) : null}
                </>
              )}
            </BreadcrumbList>
          </Breadcrumb>
        </div>

        <div className="flex shrink-0 items-center gap-2">
          {isWorkspaceLoading ? (
            <Skeleton className="h-9 w-[150px] sm:w-[200px]" />
          ) : (
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <Button
                  type="button"
                  variant="outline"
                  aria-label="Pilih workspace aktif"
                  disabled={isWorkspaceSwitching}
                  className={cn(
                    "h-9 max-w-[170px] justify-between gap-2 px-2.5 sm:max-w-[230px] sm:px-3",
                    workspaceError && "border-destructive text-destructive",
                  )}
                >
                  <span className="flex min-w-0 items-center gap-2">
                    {isWorkspaceSwitching ? (
                      <Loader2 className="h-3.5 w-3.5 shrink-0 animate-spin text-primary" />
                    ) : workspaceError ? (
                      <AlertCircle className="h-3.5 w-3.5 shrink-0 text-destructive" />
                    ) : (
                      <Building2 className="h-3.5 w-3.5 shrink-0 text-primary" />
                    )}
                    <span className="truncate text-sm font-medium">
                      {workspaceError
                        ? "Gagal memuat"
                        : currentWorkspace
                          ? currentWorkspace.name
                          : "Pilih Workspace"}
                    </span>
                    {currentWorkspace && !workspaceError ? (
                      <span className="hidden rounded bg-secondary px-1.5 py-0.5 text-[10px] font-medium text-secondary-foreground sm:inline">
                        {currentWorkspace.type_label}
                      </span>
                    ) : null}
                  </span>
                  <ChevronDown className="h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                </Button>
              </DropdownMenuTrigger>

              <DropdownMenuContent align="end" className="w-64">
                <DropdownMenuLabel className="flex items-center justify-between">
                  <span>Workspace Keuangan</span>
                  {workspaceError ? (
                    <button
                      type="button"
                      onClick={() => void refreshWorkspaces()}
                      className="inline-flex items-center gap-1 text-[11px] font-medium text-primary hover:underline"
                    >
                      <RefreshCw className="h-3 w-3" />
                      Muat ulang
                    </button>
                  ) : null}
                </DropdownMenuLabel>
                <DropdownMenuSeparator />

                {workspaceError ? (
                  <div className="px-2 py-2 text-xs text-destructive">
                    {workspaceError}
                  </div>
                ) : workspaces.length === 0 ? (
                  <div className="px-2 py-2 text-xs text-muted-foreground">
                    Anda belum memiliki workspace keuangan.
                  </div>
                ) : (
                  workspaces.map((ws) => {
                    const isActive = ws.id === currentWorkspace?.id;
                    return (
                      <DropdownMenuItem
                        key={ws.id}
                        onClick={() => void handleSwitchWorkspace(ws.id)}
                        className="flex items-center justify-between gap-2"
                      >
                        <div className="min-w-0">
                          <p className="truncate text-sm font-medium text-foreground">
                            {ws.name}
                          </p>
                          <p className="text-[11px] text-muted-foreground">
                            {ws.type_label}
                          </p>
                        </div>
                        {isActive ? (
                          <Check className="h-4 w-4 shrink-0 text-primary" />
                        ) : null}
                      </DropdownMenuItem>
                    );
                  })
                )}

                <DropdownMenuSeparator />
                <DropdownMenuItem onClick={() => setCreateDialogOpen(true)}>
                  <Plus className="h-4 w-4" />
                  <span>Buat Workspace Baru</span>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                  <Link href="/workspaces">
                    <FolderKanban className="h-4 w-4" />
                    <span>Kelola Semua Workspace</span>
                  </Link>
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          )}

          <Popover>
            <PopoverTrigger asChild>
              <Button
                type="button"
                variant="outline"
                size="icon"
                aria-label="Notifikasi"
                className="relative"
              >
                <Bell className="h-4 w-4" />
              </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-72 p-4">
              <div className="space-y-1">
                <p className="text-sm font-semibold text-foreground">
                  Notifikasi
                </p>
                <p className="text-xs text-muted-foreground">
                  Belum ada notifikasi baru. Tampilan ini bersifat visual dan
                  akan terhubung pada phase berikutnya.
                </p>
              </div>
            </PopoverContent>
          </Popover>

          <ThemeToggle />

          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button
                type="button"
                variant="outline"
                className="h-9 gap-2 px-2 sm:px-3"
                aria-label="Menu profil pengguna"
              >
                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">
                  {initials}
                </span>
                <span className="hidden max-w-[120px] truncate text-sm font-medium md:inline">
                  {displayName}
                </span>
                <ChevronDown className="hidden h-3.5 w-3.5 text-muted-foreground sm:inline" />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
              <DropdownMenuLabel className="font-normal">
                <div className="flex flex-col space-y-0.5">
                  <p className="truncate text-sm font-medium text-foreground">
                    {displayName}
                  </p>
                  {displayEmail ? (
                    <p className="truncate text-xs text-muted-foreground">
                      {displayEmail}
                    </p>
                  ) : null}
                </div>
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem asChild>
                <Link href="/workspaces">
                  <Building2 className="h-4 w-4" />
                  <span>Workspace Keuangan</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem asChild>
                <Link href="/settings">
                  <User className="h-4 w-4" />
                  <span>Profil & Preferensi</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem asChild>
                <Link href="/members">
                  <Users className="h-4 w-4" />
                  <span>Anggota Workspace</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem asChild>
                <Link href="/settings">
                  <Settings className="h-4 w-4" />
                  <span>Pengaturan</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuSeparator />
              <DropdownMenuItem
                onClick={handleLogout}
                disabled={isLoggingOut}
                className="text-destructive focus:text-destructive"
              >
                <LogOut className="h-4 w-4" />
                <span>{isLoggingOut ? "Keluar..." : "Keluar"}</span>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </header>

      <WorkspaceFormDialog
        open={createDialogOpen}
        onOpenChange={setCreateDialogOpen}
        mode="create"
      />
    </>
  );
}
