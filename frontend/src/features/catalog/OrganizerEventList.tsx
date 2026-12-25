"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonPrimary, buttonSecondary } from "@/components/ui/styles";
import { api, ApiError } from "@/lib/api-client";
import { formatDateTime, formatMoney } from "@/lib/format";
import type { CursorPage, EventStatus, EventSummary } from "@/types/api";

const STATUS: Record<EventStatus, { label: string; className: string }> = {
  DRAFT: { label: "Brouillon", className: "bg-soft text-muted border-line" },
  PUBLISHED: { label: "Publié", className: "bg-lime text-foreground border-brand/30" },
  CANCELLED: { label: "Annulé", className: "bg-danger/10 text-danger border-danger/30" },
  ENDED: { label: "Terminé", className: "bg-soft text-muted border-line" },
};

async function fetchMyEvents(): Promise<{ events: EventSummary[] } | { error: string }> {
  try {
    return { events: (await api<CursorPage<EventSummary>>("/organizer/events")).data };
  } catch (caught) {
    return { error: caught instanceof ApiError ? caught.message : "Réseau indisponible." };
  }
}

export function OrganizerEventList() {
  const searchParams = useSearchParams();
  const [events, setEvents] = useState<EventSummary[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [notice, setNotice] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  const load = useCallback(async () => {
    const result = await fetchMyEvents();
    if ("events" in result) setEvents(result.events);
    else setError(result.error);
  }, []);

  useEffect(() => {
    let cancelled = false;
    fetchMyEvents().then((result) => {
      if (cancelled) return;
      if ("events" in result) setEvents(result.events);
      else setError(result.error);
    });
    return () => {
      cancelled = true;
    };
  }, []);

  async function publish(uuid: string) {
    setBusy(uuid);
    setNotice(null);
    try {
      await api(`/organizer/events/${uuid}/publish`, { method: "POST" });
      setNotice({ tone: "success", text: "Événement publié : il est visible dans le catalogue." });
      await load();
    } catch (caught) {
      const detail = caught instanceof ApiError ? Object.values(caught.errors)[0]?.[0] ?? caught.message : "Réseau indisponible.";
      setNotice({ tone: "error", text: detail });
    } finally {
      setBusy(null);
    }
  }

  // Message transmis par le formulaire de création (texte affiché par React, jamais interprété)
  const created = searchParams.get("publie")
    ? { tone: "success" as const, text: "Événement créé et publié." }
    : searchParams.get("erreur")
      ? { tone: "error" as const, text: `Brouillon créé, mais la publication a échoué : ${searchParams.get("erreur")}` }
      : searchParams.get("brouillon")
        ? { tone: "success" as const, text: "Brouillon créé. Publiez-le quand il est prêt." }
        : null;
  const banner = notice ?? created;

  return (
    <div className="flex flex-col gap-4">
      {banner ? <Alert tone={banner.tone}>{banner.text}</Alert> : null}
      {error ? <Alert tone="error">{error}</Alert> : null}

      {events === null && !error ? (
        <div className="h-48 animate-pulse rounded-2xl bg-soft" aria-busy="true" />
      ) : events && events.length === 0 ? (
        <div className="flex flex-col items-center gap-4 rounded-2xl border border-dashed border-line p-12 text-center">
          <p className="text-muted">Vous n&apos;avez pas encore créé d&apos;événement.</p>
          <Link href="/organizer/evenements/nouveau" className={buttonPrimary}>
            Créer mon premier événement
          </Link>
        </div>
      ) : (
        <ul className="divide-y divide-line rounded-2xl border border-line">
          {events?.map((event) => {
            // Date passée : « Terminé » tout de suite, sans attendre le changement de statut côté serveur
            const status = event.status === "PUBLISHED" && event.phase === "ENDED" ? STATUS.ENDED : STATUS[event.status];
            const locked = event.phase === "ONGOING" || event.phase === "ENDED";
            const sold = (event.ticket_types ?? []).reduce((sum, t) => sum + (t.quantity_sold ?? 0), 0);
            const total = (event.ticket_types ?? []).reduce((sum, t) => sum + (t.quantity_total ?? 0), 0);
            return (
              <li key={event.uuid} className="flex flex-wrap items-center gap-4 p-4">
                <div className="flex min-w-60 flex-1 flex-col gap-1">
                  <div className="flex items-center gap-2">
                    <span className={`rounded-full border px-2 py-0.5 text-xs font-medium ${status.className}`}>{status.label}</span>
                    <span className="font-medium">{event.title}</span>
                  </div>
                  <span className="text-sm text-muted first-letter:uppercase">
                    {formatDateTime(event.starts_at)}
                    {event.venue ? ` · ${event.venue.name}` : ""}
                  </span>
                  {event.plan ? (
                    <span className="text-xs text-muted">
                      Formule {event.plan.name} · commission {event.plan.commission_label}
                      {event.is_featured && event.featured_until ? ` · à la une jusqu’au ${formatDateTime(event.featured_until)}` : ""}
                      {event.plan_charge?.status === "PENDING"
                        ? ` · frais de ${formatMoney(event.plan_charge.amount, event.plan_charge.currency)} à régler avant publication`
                        : ""}
                    </span>
                  ) : null}
                </div>
                <span className="text-sm text-muted">
                  {sold} / {total} billets vendus
                </span>
                <div className="flex gap-2">
                  {event.status === "PUBLISHED" || event.status === "ENDED" ? (
                    <Link href={`/evenements/${event.uuid}`} className={buttonSecondary}>
                      Voir
                    </Link>
                  ) : null}
                  {(event.status === "PUBLISHED" || event.status === "DRAFT") && event.phase !== "ENDED" ? (
                    <Link href={`/organizer/evenements/${event.uuid}/billets`} className={buttonSecondary}>
                      Billets
                    </Link>
                  ) : null}
                  {event.status === "PUBLISHED" ? (
                    <Link href={`/organizer/evenements/${event.uuid}/controle`} className={buttonSecondary}>
                      Contrôle
                    </Link>
                  ) : null}
                  {event.status === "DRAFT" && !locked ? (
                    <button type="button" className={buttonPrimary} disabled={busy === event.uuid} onClick={() => publish(event.uuid)}>
                      {busy === event.uuid ? "Publication…" : "Publier"}
                    </button>
                  ) : null}
                </div>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
