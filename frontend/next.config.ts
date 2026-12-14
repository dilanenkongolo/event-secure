import type { NextConfig } from "next";

const isDev = process.env.NODE_ENV !== "production";
/** nginx, vu depuis la machine hôte (IPv4 : nginx n'écoute pas sur ::1). */
const apiInternalUrl = process.env.API_INTERNAL_URL ?? "http://127.0.0.1";

/**
 * Content Security Policy (OWASP A03 / A05).
 * Version initiale : 'unsafe-inline' reste nécessaire pour les scripts inline de Next.js
 * tant que la CSP à nonce (générée dans proxy.ts) n'est pas en place.
 */
const csp = [
  "default-src 'self'",
  `script-src 'self' 'unsafe-inline'${isDev ? " 'unsafe-eval'" : ""}`,
  "style-src 'self' 'unsafe-inline'",
  "img-src 'self' data: blob:",
  "font-src 'self'",
  // L'API est servie sur la même origine (/api, /sanctum) : aucune autre destination
  `connect-src 'self'${isDev ? " ws: wss:" : ""}`,
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  "frame-ancestors 'none'",
  ...(isDev ? [] : ["upgrade-insecure-requests"]),
].join("; ");

const securityHeaders = [
  { key: "Content-Security-Policy", value: csp },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  // La caméra reste autorisée sur le site lui-même pour l'écran de scan des agents.
  { key: "Permissions-Policy", value: "camera=(self), microphone=(), geolocation=()" },
  ...(isDev
    ? []
    : [{ key: "Strict-Transport-Security", value: "max-age=63072000; includeSubDomains; preload" }]),
];

const nextConfig: NextConfig = {
  poweredByHeader: false,
  reactStrictMode: true,
  cacheComponents: true,
  partialPrefetching: true,
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  /**
   * Via http://localhost, nginx envoie /api et /sanctum à Laravel avant d'atteindre Next.js.
   * Ces réécritures couvrent l'accès direct à http://localhost:3000.
   */
  async rewrites() {
    return [
      { source: "/api/:path*", destination: `${apiInternalUrl}/api/:path*` },
      { source: "/sanctum/:path*", destination: `${apiInternalUrl}/sanctum/:path*` },
    ];
  },
  async headers() {
    return [{ source: "/:path*", headers: securityHeaders }];
  },
};

export default nextConfig;
