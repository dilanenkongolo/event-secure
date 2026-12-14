import { TIME_ZONE } from "@/lib/config";
import type { Currency } from "@/types/api";

const dateTime = new Intl.DateTimeFormat("fr-FR", {
  timeZone: TIME_ZONE,
  weekday: "long",
  day: "numeric",
  month: "long",
  year: "numeric",
  hour: "2-digit",
  minute: "2-digit",
});

const shortDate = new Intl.DateTimeFormat("fr-FR", {
  timeZone: TIME_ZONE,
  day: "numeric",
  month: "short",
});

const time = new Intl.DateTimeFormat("fr-FR", {
  timeZone: TIME_ZONE,
  hour: "2-digit",
  minute: "2-digit",
});

export function formatDateTime(iso: string): string {
  return dateTime.format(new Date(iso));
}

export function formatShortDate(iso: string): string {
  return shortDate.format(new Date(iso));
}

export function formatTime(iso: string): string {
  return time.format(new Date(iso));
}

/** Montant en unités mineures → « 15 000 CDF », « 25,00 $US ». */
export function formatMoney(minor: number, currency: Currency): string {
  return new Intl.NumberFormat("fr-FR", {
    style: "currency",
    currency,
    minimumFractionDigits: currency === "CDF" ? 0 : 2,
    maximumFractionDigits: 2,
  }).format(minor / 100);
}

/**
 * Saisie utilisateur (« 15000 », « 25,50 ») → entier en unités mineures, sans flottant.
 * Renvoie null si le format est invalide.
 */
export function toMinorUnits(input: string): number | null {
  const match = input.trim().replace(/\s/g, "").match(/^(\d{1,12})(?:[.,](\d{1,2}))?$/);
  if (!match) return null;
  const [, units, decimals = ""] = match;
  return Number(units) * 100 + Number(decimals.padEnd(2, "0"));
}

/** Valeur d'un <input type="datetime-local"> (heure locale du navigateur) → ISO 8601. */
export function localInputToIso(value: string): string {
  return new Date(value).toISOString();
}

/** Limite une redirection à un chemin interne (pas de redirection ouverte, OWASP A01). */
export function safeInternalPath(value: string | null | undefined, fallback: string): string {
  if (!value || !value.startsWith("/") || value.startsWith("//") || value.startsWith("/\\")) {
    return fallback;
  }
  return value;
}
