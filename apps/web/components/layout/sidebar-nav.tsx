"use client";

import * as React from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { ChevronDown, Landmark } from "lucide-react";
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from "@/components/ui/tooltip";
import { navigationGroups, type NavItem } from "@/lib/navigation";
import { cn } from "@/lib/utils";

interface SidebarNavProps {
  collapsed?: boolean;
  onNavigate?: () => void;
}

export function SidebarNav({
  collapsed = false,
  onNavigate,
}: SidebarNavProps) {
  const pathname = usePathname();
  const [openMenus, setOpenMenus] = React.useState<Record<string, boolean>>({});

  const isItemActive = React.useCallback(
    (item: NavItem) =>
      pathname === item.href ||
      pathname.startsWith(`${item.href}/`) ||
      Boolean(
        item.children?.some(
          (sub) => pathname === sub.href || pathname.startsWith(`${sub.href}/`),
        ),
      ),
    [pathname],
  );

  React.useEffect(() => {
    const activeParent = navigationGroups
      .flatMap((group) => group.items)
      .find((item) => item.children && isItemActive(item));
    if (activeParent) {
      setOpenMenus((prev) => ({ ...prev, [activeParent.id]: true }));
    }
  }, [isItemActive]);

  const toggleSubmenu = (id: string) => {
    setOpenMenus((prev) => ({ ...prev, [id]: !prev[id] }));
  };

  return (
    <div className="flex h-full flex-col bg-card text-card-foreground">
      <div
        className={cn(
          "flex h-16 shrink-0 items-center border-b border-border px-4",
          collapsed ? "justify-center px-2" : "gap-3",
        )}
      >
        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-subtle">
          <Landmark className="h-4 w-4" />
        </div>
        {!collapsed ? (
          <div className="min-w-0">
            <p className="truncate text-sm font-semibold tracking-tight text-foreground">
              Keuangan Personal
            </p>
            <p className="truncate text-[11px] text-muted-foreground">
              Double-Entry IDR
            </p>
          </div>
        ) : null}
      </div>

      <nav
        aria-label="Navigasi utama"
        className="flex-1 space-y-6 overflow-y-auto px-3 py-4"
      >
        {navigationGroups.map((group) => (
          <div key={group.title} className="space-y-1.5">
            {!collapsed ? (
              <p className="px-2.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                {group.title}
              </p>
            ) : (
              <div className="mx-auto my-2 h-px w-6 bg-border" />
            )}

            <ul className="space-y-1">
              {group.items.map((item) => {
                const Icon = item.icon;
                const active = isItemActive(item);
                const hasChildren = Boolean(item.children?.length);
                const isSubmenuOpen = Boolean(openMenus[item.id]);

                if (collapsed) {
                  return (
                    <li key={item.id}>
                      <Tooltip>
                        <TooltipTrigger asChild>
                          <Link
                            href={item.href}
                            onClick={onNavigate}
                            aria-label={item.label}
                            className={cn(
                              "flex h-10 w-full items-center justify-center rounded-md transition-colors",
                              active
                                ? "bg-primary/10 text-primary"
                                : "text-muted-foreground hover:bg-accent hover:text-foreground",
                            )}
                          >
                            <Icon className="h-4 w-4" />
                          </Link>
                        </TooltipTrigger>
                        <TooltipContent side="right">
                          {item.label}
                        </TooltipContent>
                      </Tooltip>
                    </li>
                  );
                }

                return (
                  <li key={item.id}>
                    <div className="flex items-center gap-1">
                      <Link
                        href={item.href}
                        onClick={onNavigate}
                        className={cn(
                          "flex flex-1 items-center gap-3 rounded-md px-2.5 py-2 text-sm transition-colors",
                          active
                            ? "bg-primary/10 font-medium text-primary"
                            : "text-muted-foreground hover:bg-accent hover:text-foreground",
                        )}
                      >
                        <Icon
                          className={cn(
                            "h-4 w-4 shrink-0",
                            active ? "text-primary" : "text-muted-foreground",
                          )}
                        />
                        <span className="truncate">{item.label}</span>
                      </Link>
                      {hasChildren ? (
                        <button
                          type="button"
                          onClick={() => toggleSubmenu(item.id)}
                          aria-label={`Tampilkan submenu ${item.label}`}
                          aria-expanded={isSubmenuOpen}
                          className="rounded-md p-1.5 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                        >
                          <ChevronDown
                            className={cn(
                              "h-3.5 w-3.5 transition-transform",
                              isSubmenuOpen && "rotate-180",
                            )}
                          />
                        </button>
                      ) : null}
                    </div>

                    {hasChildren && isSubmenuOpen ? (
                      <ul className="ml-4 mt-1 space-y-0.5 border-l border-border pl-4">
                        {item.children?.map((subItem) => {
                          const subActive =
                            subItem.href === "/transactions"
                              ? pathname === "/transactions" ||
                                (pathname.startsWith("/transactions/") &&
                                  !pathname.startsWith("/transactions/income") &&
                                  !pathname.startsWith("/transactions/expense") &&
                                  !pathname.startsWith("/transactions/transfer"))
                              : pathname === subItem.href ||
                                pathname.startsWith(`${subItem.href}/`);
                          return (
                            <li key={subItem.href}>
                              <Link
                                href={subItem.href}
                                onClick={onNavigate}
                                className={cn(
                                  "block rounded-md px-2.5 py-1.5 text-xs transition-colors",
                                  subActive
                                    ? "bg-primary/10 font-medium text-primary"
                                    : "text-muted-foreground hover:bg-accent hover:text-foreground",
                                )}
                              >
                                {subItem.label}
                              </Link>
                            </li>
                          );
                        })}
                      </ul>
                    ) : null}
                  </li>
                );
              })}
            </ul>
          </div>
        ))}
      </nav>

      {!collapsed ? (
        <div className="border-t border-border px-4 py-3 text-[11px] text-muted-foreground">
          <p className="font-medium text-foreground">Zona Waktu: Asia/Jakarta</p>
          <p>Mata Uang: IDR</p>
        </div>
      ) : null}
    </div>
  );
}
