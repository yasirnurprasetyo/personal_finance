/**
 * Design Tokens — Personal Finance Accounting System
 * Seluruh nilai visual mengacu pada CSS variables di app/globals.css
 * dan ekstensi tema di tailwind.config.ts.
 */
export const designTokens = {
  brand: {
    primary: "indigo-600 (light) / indigo-500 (dark)",
    background: "slate-50 (light) / slate-950 (dark)",
    surface: "white (light) / slate-900 (dark)",
    textPrimary: "slate-900 (light) / slate-50 (dark)",
    textSecondary: "slate-500 (light) / slate-400 (dark)",
    border: "slate-200 (light) / slate-800 (dark)",
  },
  status: {
    success: "green-600 / semantic token `success`",
    warning: "amber-500 / semantic token `warning`",
    danger: "red-500 / semantic token `destructive`",
  },
  typography: {
    pageTitle: "text-page-title (24px / 600)",
    sectionTitle: "text-section-title (18px / 600)",
    cardTitle: "text-card-title (16px / 600)",
    body: "text-sm (14px) / text-base (16px)",
    caption: "text-caption (12px)",
    financialNumeric: "font-mono tabular-nums-finance",
  },
  spacing: {
    fieldGap: "space-y-2 (8px)",
    formGroupGap: "space-y-4 (16px)",
    sectionGap: "space-y-6 (24px)",
    pagePadding: "px-4 py-6 sm:px-6 lg:px-8",
  },
  radius: {
    sm: "calc(var(--radius) - 4px) — 4px",
    md: "calc(var(--radius) - 2px) — 6px",
    lg: "var(--radius) — 8px",
  },
  shadows: {
    subtle: "shadow-subtle",
    surface: "shadow-surface",
  },
  layoutWidth: {
    appShell: "max-w-app-shell (1440px)",
    formNarrow: "max-w-form-narrow (640px)",
    formWide: "max-w-form-wide (896px)",
  },
  breakpoints: {
    sm: "640px",
    md: "768px",
    lg: "1024px",
    xl: "1280px",
    "2xl": "1536px",
  },
  componentStates: {
    focusRing:
      "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2",
    disabled: "disabled:pointer-events-none disabled:opacity-50",
    hoverSurface: "hover:bg-muted/50 transition-colors",
    invalidInput: "border-destructive focus-visible:ring-destructive",
  },
} as const;
