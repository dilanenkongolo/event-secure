"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonSecondary } from "@/components/ui/styles";
import { useSignedIn } from "@/features/checkout/useSignedIn";
import { NOTIFICATIONS_CHANGED } from "@/features/notifications/NotificationBell";
import { ApiError, api } from "@/lib/api-client";
import type { AppNotification, NotificationLevel } from "@/types/api";

type Page = { data: AppNotification[]; meta: { unread_count: number; next_cursor: string | null } };

const dot: Record<NotificationLevel, string> = {
  info: "bg-muted",
  success: "bg-brand",
  warning: "bg-amber-500",
  danger: "bg-danger",
};

/** Seuls les liens internes sont suivis (jamais d'URL absolue venant de la charge utile). */
function internalPath(url: string | null): string | null {
  return url && url.startsWith("/") && !url.startsWith("//") ? url : null;
}

function when(iso: string): string {
  return new Intl.DateTimeFormat("fr-FR", { dateStyle: "medium", timeStyle: "short" }).format(new Date(iso));
}

export function NotificationList() {
  const user = useSignedIn();
  const signedIn = !!user;
  const [items, setItems] = useState<AppNotification[] | undefined>();
  const [cursor, setCursor] = useState<string | null>(null);
  const [unread, setUnread] = useState(0);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const fetchPage = useCallback(
    (after: string | null) =>
      api<Page>(`/notifications${after ? `?cursor=${encodeURIComponent(after)}` : ""}`).then((page) => {
        setItems((prev) => (after && prev ? [...prev, ...page.data] : page.data));
        setCursor(page.meta.next_cursor);
        setUnread(page.meta.unread_count);
      }),
    [],
  );

  useEffect(() => {
    if (!signedIn) return;
    fetchPage(null).catch((e) => setError(e instanceof ApiError ? e.message : "Chargement impossible."));
  }, [signedIn, fetchPage]);

  const changed = () => window.dispatchEvent(new Event(NOTIFICATIONS_CHANGED));

  async function markRead(n: AppNotification) {
    if (n.read_at) return;
    await api(`/notifications/${n.id}/read`, { method: "POST" }).catch(() => undefined);
    setItems((prev) => prev?.map((i) => (i.id === n.id ? { ...i, read_at: new Date().toISOString() } : i)));
    setUnread((u) => Math.max(0, u - 1));
    changed();
  }

  async function markAll() {
    setBusy(true);
    try {
      await api("/notifications/read-all", { method: "POST" });
      const now = new Date().toISOString();
      setItems((prev) => prev?.map((i) => ({ ...i, read_at: i.read_at ?? now })));
      setUnread(0);
      changed();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Action impossible.");
    } finally {
      setBusy(false);
    }
  }

  async function more() {
    setBusy(true);
    await fetchPage(cursor).catch(() => setError("Chargement impossible."));
    setBusy(false);
  }

  if (items === undefined) {
    return error ? <Alert tone="error">{error}</Alert> : <div className="h-64 animate-pulse rounded-2xl bg-soft" />;
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between gap-4">
        <p className="text-sm text-muted">
          {unread > 0 ? `${unread} non lue${unread > 1 ? "s" : ""}` : "Tout est lu."}
        </p>
        {unread > 0 ? (
          <button type="button" onClick={markAll} disabled={busy} className={buttonSecondary}>
            Tout marquer comme lu
          </button>
        ) : null}
      </div>

      {error ? <Alert tone="error">{error}</Alert> : null}

      {items.length === 0 ? (
        <div className="rounded-2xl border border-dashed border-line p-10 text-center text-muted">
          Aucune notification pour le moment.
        </div>
      ) : (
        <ul className="divide-y divide-line overflow-hidden rounded-2xl border border-line">
          {items.map((n) => {
            const href = internalPath(n.url);
            const content = (
              <>
                <span
                  aria-hidden
                  className={`mt-1.5 size-2.5 shrink-0 rounded-full ${n.read_at ? "bg-transparent ring-1 ring-line" : dot[n.level]}`}
                />
                <span className="flex min-w-0 flex-col gap-0.5">
                  <span className={`text-sm ${n.read_at ? "text-muted" : "font-semibold"}`}>
                    {n.title}
                    {n.read_at ? null : <span className="sr-only"> (non lue)</span>}
                  </span>
                  <span className="text-sm text-muted">{n.body}</span>
                  <time dateTime={n.created_at} className="text-xs text-muted">
                    {when(n.created_at)}
                  </time>
                </span>
              </>
            );
            const row = `flex w-full gap-3 px-4 py-3 text-left hover:bg-soft ${n.read_at ? "" : "bg-soft/50"}`;

            return (
              <li key={n.id}>
                {href ? (
                  <Link href={href} onClick={() => markRead(n)} className={row}>
                    {content}
                  </Link>
                ) : (
                  <button type="button" onClick={() => markRead(n)} className={row}>
                    {content}
                  </button>
                )}
              </li>
            );
          })}
        </ul>
      )}

      {cursor ? (
        <button type="button" onClick={more} disabled={busy} className={`${buttonSecondary} self-center`}>
          Plus anciennes
        </button>
      ) : null}
    </div>
  );
}
