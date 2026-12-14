/**
 * Le navigateur appelle l'API sur la même origine (/api, /sanctum) : nginx la transmet à
 * Laravel, et `next.config.ts` fait de même quand on ouvre directement http://localhost:3000.
 * Les cookies de session restent ainsi HttpOnly et sans CORS.
 */
export const API_PREFIX = "/api/v1";

/**
 * Adresse de l'API vue depuis le serveur Next.js (composants serveur).
 * 127.0.0.1 plutôt que localhost : nginx n'écoute qu'en IPv4.
 */
export const API_INTERNAL_URL = process.env.API_INTERNAL_URL ?? "http://127.0.0.1";

/** Fuseau d'affichage des dates (RDC, Kinshasa). */
export const TIME_ZONE = "Africa/Kinshasa";
