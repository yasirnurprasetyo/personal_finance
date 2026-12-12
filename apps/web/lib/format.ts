import { env } from "@/lib/env";

const idNumberFormatter = new Intl.NumberFormat("id-ID", {
  minimumFractionDigits: 0,
  maximumFractionDigits: 2,
});

const idCurrencyFormatter = new Intl.NumberFormat("id-ID", {
  style: "currency",
  currency: "IDR",
  minimumFractionDigits: 0,
  maximumFractionDigits: 2,
});

/**
 * Format angka atau string desimal ke format angka Indonesia (contoh: 1.250.000,50).
 * Hanya untuk keperluan tampilan UI, bukan kalkulasi akuntansi.
 */
export function formatNumberId(value: number | string): string {
  const numericValue =
    typeof value === "number" ? value : Number(value.replace(",", "."));
  if (Number.isNaN(numericValue)) {
    return "0";
  }
  return idNumberFormatter.format(numericValue);
}

/**
 * Format nominal ke format mata uang IDR Indonesia (contoh: Rp 1.250.000).
 */
export function formatIdr(value: number | string): string {
  const numericValue =
    typeof value === "number" ? value : Number(value.replace(",", "."));
  if (Number.isNaN(numericValue)) {
    return "Rp 0";
  }
  return idCurrencyFormatter.format(numericValue);
}

/**
 * Normalisasi input nominal Indonesia menjadi string desimal standar (titik sebagai pemisah desimal)
 * agar siap dikirim ke API tanpa kehilangan presisi floating-point.
 */
export function normalizeIdrInput(raw: string): string {
  const sanitized = raw.replace(/[^\d,]/g, "");
  if (!sanitized) {
    return "";
  }

  const [integerPartRaw = "", ...decimalParts] = sanitized.split(",");
  const integerPart = integerPartRaw.replace(/^0+(?=\d)/, "") || "0";

  if (decimalParts.length === 0) {
    return integerPart;
  }

  const decimalPart = decimalParts.join("").slice(0, 2);
  return `${integerPart}.${decimalPart}`;
}

/**
 * Format string desimal standar ("1250000.50") ke tampilan input Indonesia ("1.250.000,50").
 */
export function formatIdrInputDisplay(normalized: string): string {
  if (!normalized) {
    return "";
  }

  const [intRaw = "", decRaw] = normalized.split(".");
  const digitsOnly = intRaw.replace(/\D/g, "");
  if (!digitsOnly) {
    return "";
  }

  const groupedInt = digitsOnly.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
  return decRaw !== undefined ? `${groupedInt},${decRaw}` : groupedInt;
}

/**
 * Format tanggal ke standar DD/MM/YYYY dengan zona waktu Asia/Jakarta.
 */
export function formatDateId(value: Date | string): string {
  const date = typeof value === "string" ? new Date(value) : value;
  if (Number.isNaN(date.getTime())) {
    return "-";
  }

  return new Intl.DateTimeFormat("id-ID", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    timeZone: env.timezone,
  }).format(date);
}
