import { API_PREFIX } from "@/lib/config";
import type { ValidationErrors } from "@/types/api";

/**
 * Client HTTP du navigateur pour l'API (Sanctum, mode SPA).
 *
 * - Le cookie de session est HttpOnly : le JavaScript ne le voit jamais.
 * - Les requêtes qui modifient l'état portent l'en-tête X-XSRF-TOKEN, recopié du cookie
 *   XSRF-TOKEN que pose GET /sanctum/csrf-cookie (protection CSRF, OWASP A01).
 */

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly errors: ValidationErrors = {},
    /** Code applicatif renvoyé par l'API (ex. « mfa_setup_required »). */
    public readonly code?: string,
  ) {
    super(message);
    this.name = "ApiError";
  }

  /** Premier message d'erreur d'un champ, ou undefined. */
  field(name: string): string | undefined {
    return this.errors[name]?.[0];
  }
}

const UNSAFE_METHODS = new Set(["POST", "PUT", "PATCH", "DELETE"]);

function readCookie(name: string): string | null {
  const prefix = `${name}=`;
  const found = document.cookie.split("; ").find((c) => c.startsWith(prefix));
  return found ? decodeURIComponent(found.slice(prefix.length)) : null;
}

/** Obtient (ou renouvelle) le cookie XSRF-TOKEN. */
export async function ensureCsrfCookie(force = false): Promise<void> {
  if (!force && readCookie("XSRF-TOKEN")) return;
  await fetch("/sanctum/csrf-cookie", { credentials: "same-origin" });
}

type RequestOptions = {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  body?: unknown;
  signal?: AbortSignal;
  /** En-têtes supplémentaires (ex. Idempotency-Key). */
  headers?: Record<string, string>;
};

async function send(path: string, { method = "GET", body, signal, headers: extra }: RequestOptions): Promise<Response> {
  const headers: Record<string, string> = { ...extra, Accept: "application/json" };

  if (body !== undefined) headers["Content-Type"] = "application/json";

  if (UNSAFE_METHODS.has(method)) {
    const token = readCookie("XSRF-TOKEN");
    if (token) headers["X-XSRF-TOKEN"] = token;
  }

  return fetch(`${API_PREFIX}${path}`, {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
    credentials: "same-origin",
    signal,
  });
}

function messageFor(status: number, payload: { message?: string } | null): string {
  if (status === 401) return "Vous devez être connecté.";
  if (status === 403) return payload?.message && payload.message !== "This action is unauthorized."
    ? payload.message
    : "Vous n'avez pas l'autorisation d'effectuer cette action.";
  if (status === 404) return "Ressource introuvable.";
  if (status === 419) return "Votre session a expiré. Réessayez.";
  if (status === 429) return payload?.message ?? "Trop de tentatives. Patientez avant de réessayer.";
  if (status >= 500) {
    // En local, une réponse sans corps JSON signifie presque toujours que l'API (Docker) est arrêtée
    if (process.env.NODE_ENV === "development" && !payload) {
      return "API injoignable : démarrez Docker puis lancez « docker compose up -d » à la racine du projet.";
    }
    return "Le service est momentanément indisponible.";
  }
  return payload?.message ?? "La requête a échoué.";
}

export async function api<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const method = options.method ?? "GET";

  if (UNSAFE_METHODS.has(method)) await ensureCsrfCookie();

  let response = await send(path, options);

  // Jeton CSRF expiré (419) : on le renouvelle une fois et on rejoue la requête
  if (response.status === 419 && UNSAFE_METHODS.has(method)) {
    await ensureCsrfCookie(true);
    response = await send(path, options);
  }

  if (response.status === 204) return undefined as T;

  const payload = await response.json().catch(() => null);

  if (!response.ok) {
    // Les messages des codes applicatifs (MFA) sont rédigés côté API pour l'utilisateur
    const message = payload?.code && payload?.message ? payload.message : messageFor(response.status, payload);
    throw new ApiError(response.status, message, payload?.errors ?? {}, payload?.code);
  }

  return payload as T;
}
