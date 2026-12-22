"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { api } from "@/lib/api-client";

/** Événement émis par la page des notifications quand elle marque des éléments comme lus. */
export const NOTIFICATIONS_CHANGED = "notifications:changed";

const POLL_MS = 60_000;

/**
 * Cloche de l'en-tête : nombre de notifications non lues, rafraîchi toutes les minutes
 * tant que l'onglet est visible (pas de requêtes inutiles en arrière-plan).
 */
export function NotificationBell() {
  const [unread, setUnread] = useState(0);

  useEffect(() => {
    let cancelled = false;

    const load = () => {
      if (document.visibilityState !== "visible") return;
      api<{ data: { unread_count: number } }>("/notifications/unread-count")
        .then(({ data }) => {
          if (!cancelled) setUnread(data.unread_count);
        })
        .catch(() => undefined);
    };

    load();
    const timer = window.setInterval(load, POLL_MS);
    document.addEventListener("visibilitychange", load);
    window.addEventListener(NOTIFICATIONS_CHANGED, load);

    return () => {
      cancelled = true;
      window.clearInterval(timer);
      document.removeEventListener("visibilitychange", load);
      window.removeEventListener(NOTIFICATIONS_CHANGED, load);
    };
  }, []);

  const label = unread > 0 ? `Notifications : ${unread} non lue${unread > 1 ? "s" : ""}` : "Notifications";

  return (
    <Link
      href="/notifications"
      aria-label={label}
      title={label}
      className="relative grid size-9 place-items-center rounded-lg text-slate-300 hover:bg-white/10 hover:text-white"
    >
      <svg aria-hidden viewBox="0 0 24 24" className="size-5" fill="none" stroke="currentColor" strokeWidth={1.8}>
        <path strokeLinecap="round" strokeLinejoin="round" d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
        <path strokeLinecap="round" d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
      </svg>
      {unread > 0 ? (
        <span className="absolute -right-0.5 -top-0.5 grid min-w-4 place-items-center rounded-full bg-danger px-1 text-[10px] font-semibold leading-4 text-white">
          {unread > 99 ? "99+" : unread}
        </span>
      ) : null}
    </Link>
  );
}
