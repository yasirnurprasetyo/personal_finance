export const env = {
  apiUrl: process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000",
  appName:
    process.env.NEXT_PUBLIC_APP_NAME ?? "Sistem Akuntansi Keuangan Personal",
  timezone: process.env.NEXT_PUBLIC_TIMEZONE ?? "Asia/Jakarta",
} as const;
