import { env } from "./env";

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
  const date = typeof value === "string" ? parseDateValue(value) : value;
  if (!date || Number.isNaN(date.getTime())) {
    return "-";
  }

  return new Intl.DateTimeFormat("id-ID", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    timeZone: env.timezone,
  }).format(date);
}

/**
 * Konversi Date ke format kalender YYYY-MM-DD sesuai zona waktu Asia/Jakarta.
 */
export function formatDateToYmdJakarta(date: Date): string {
  const parts = new Intl.DateTimeFormat("en-CA", {
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    timeZone: env.timezone,
  }).formatToParts(date);

  const year = parts.find((p) => p.type === "year")?.value ?? "1970";
  const month = parts.find((p) => p.type === "month")?.value ?? "01";
  const day = parts.find((p) => p.type === "day")?.value ?? "01";

  return `${year}-${month}-${day}`;
}

/**
 * Parse string YYYY-MM-DD menjadi Date lokal tengah hari agar aman saat dirender DatePicker.
 */
export function parseYmdToDate(ymd: string): Date | undefined {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd.trim());
  if (!match) {
    return undefined;
  }

  const year = Number(match[1]);
  const month = Number(match[2]) - 1;
  const day = Number(match[3]);
  const date = new Date(year, month, day, 12, 0, 0);

  return Number.isNaN(date.getTime()) ? undefined : date;
}

function parseDateValue(value: string): Date | undefined {
  if (/^\d{4}-\d{2}-\d{2}$/.test(value.trim())) {
    return parseYmdToDate(value.trim());
  }
  const parsed = new Date(value);
  return Number.isNaN(parsed.getTime()) ? undefined : parsed;
}

/**
 * Parse string desimal non-negatif (maks 2 digit desimal) ke unit terkecil (sen / integer BigInt)
 * agar perhitungan saldo & keseimbangan jurnal tidak pernah memakai binary float.
 */
const ZERO_BIGINT = BigInt(0);
const HUNDRED_BIGINT = BigInt(100);

export function parseDecimalToCents(value: string): bigint | null {
  const trimmed = value.trim();
  if (!trimmed) {
    return ZERO_BIGINT;
  }

  const match = /^(\d{1,18})(?:\.(\d{1,2}))?$/.exec(trimmed);
  if (!match) {
    return null;
  }

  const whole = BigInt(match[1] ?? "0");
  const fracRaw = (match[2] ?? "").padEnd(2, "0");
  const frac = BigInt(fracRaw);

  return whole * HUNDRED_BIGINT + frac;
}

export function formatCentsToDecimal(cents: bigint): string {
  const negative = cents < ZERO_BIGINT;
  const abs = negative ? -cents : cents;
  const whole = abs / HUNDRED_BIGINT;
  const frac = (abs % HUNDRED_BIGINT).toString().padStart(2, "0");

  return `${negative ? "-" : ""}${whole.toString()}.${frac}`;
}

export function sumDecimalStrings(values: string[]): string {
  let total = ZERO_BIGINT;
  for (const val of values) {
    const parsed = parseDecimalToCents(val);
    if (parsed !== null) {
      total += parsed;
    }
  }
  return formatCentsToDecimal(total);
}

export function diffDecimalStrings(left: string, right: string): string {
  const leftCents = parseDecimalToCents(left) ?? ZERO_BIGINT;
  const rightCents = parseDecimalToCents(right) ?? ZERO_BIGINT;
  const diff = leftCents >= rightCents ? leftCents - rightCents : rightCents - leftCents;
  return formatCentsToDecimal(diff);
}

export function compareDecimalStrings(left: string, right: string): number {
  const leftCents = parseDecimalToCents(left) ?? ZERO_BIGINT;
  const rightCents = parseDecimalToCents(right) ?? ZERO_BIGINT;
  if (leftCents === rightCents) {
    return 0;
  }
  return leftCents > rightCents ? 1 : -1;
}
