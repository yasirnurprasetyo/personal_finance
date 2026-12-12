"use client";

import * as React from "react";
import * as DialogPrimitive from "@radix-ui/react-dialog";
import { X } from "lucide-react";
import { AppHeader } from "@/components/layout/app-header";
import { SidebarNav } from "@/components/layout/sidebar-nav";
import { cn } from "@/lib/utils";

export function AppShell({ children }: { children: React.ReactNode }) {
  const [sidebarCollapsed, setSidebarCollapsed] = React.useState(false);
  const [mobileDrawerOpen, setMobileDrawerOpen] = React.useState(false);

  return (
    <div className="flex min-h-screen w-full overflow-x-hidden bg-background">
      {/* Desktop Sidebar */}
      <aside
        className={cn(
          "hidden shrink-0 border-r border-border bg-card transition-[width] duration-200 lg:sticky lg:top-0 lg:flex lg:h-screen lg:flex-col",
          sidebarCollapsed ? "lg:w-[68px]" : "lg:w-64",
        )}
      >
        <SidebarNav collapsed={sidebarCollapsed} />
      </aside>

      {/* Mobile & Tablet Drawer */}
      <DialogPrimitive.Root
        open={mobileDrawerOpen}
        onOpenChange={setMobileDrawerOpen}
      >
        <DialogPrimitive.Portal>
          <DialogPrimitive.Overlay className="fixed inset-0 z-40 bg-slate-950/50 backdrop-blur-[1px] lg:hidden" />
          <DialogPrimitive.Content
            aria-label="Menu navigasi mobile"
            className="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] border-r border-border bg-card shadow-surface focus:outline-none lg:hidden"
          >
            <DialogPrimitive.Title className="sr-only">
              Menu Navigasi
            </DialogPrimitive.Title>
            <DialogPrimitive.Close
              aria-label="Tutup menu navigasi"
              className="absolute right-3 top-4 z-10 rounded-md p-1.5 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
              <X className="h-4 w-4" />
            </DialogPrimitive.Close>
            <SidebarNav onNavigate={() => setMobileDrawerOpen(false)} />
          </DialogPrimitive.Content>
        </DialogPrimitive.Portal>
      </DialogPrimitive.Root>

      {/* Main Content Area */}
      <div className="flex min-w-0 flex-1 flex-col">
        <AppHeader
          sidebarCollapsed={sidebarCollapsed}
          onToggleSidebarCollapse={() => setSidebarCollapsed((prev) => !prev)}
          onOpenMobileDrawer={() => setMobileDrawerOpen(true)}
        />
        <main className="mx-auto w-full max-w-app-shell flex-1 px-4 py-6 sm:px-6 lg:px-8">
          {children}
        </main>
      </div>
    </div>
  );
}
