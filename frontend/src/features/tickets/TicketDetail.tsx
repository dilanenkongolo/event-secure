"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonPrimary } from "@/components/ui/styles";
import { useSignedIn } from "@/features/checkout/useSignedIn";
import { ApiError, api } from "@/lib/api-client";
import { API_PREFIX } from "@/lib/config";
import { formatDateTime, formatTime } from "@/lib/format";
import type { Resource, Ticket } from "@/types/api";

export function TicketDetail({ uuid }: { uuid: string }) {
  const user = useSignedIn();
  const [ticket, setTicket] = useState<Ticket | null | undefined>();
  const [error, setError] = useState<string | null>(null);
  const [downloading, setDownloading] = useState(false);

  useEffect(() => {
    if (!user) return;
    let cancelled = false;
    api<Resource<Ticket>>(`/tickets/${uuid}`)
      .then(({ data }) => !cancelled && setTicket(data))
      .catch((e) => {
        if (cancelled) return;
        if (e instanceof ApiError && e.status === 404) setTicket(null);
        else setError(e.message);
      });
    return () => {
      cancelled = true;
    };
  }, [user, uuid]);

  async function download() {
    setDownloading(true);
    setError(null);
    try {
      // Lien signé valable quelques minutes, servi par notre propre domaine
      const { data } = await api<{ data: { url: string } }>(`/tickets/${uuid}/download`);
      if (!data.url.startsWith("/api/")) throw new Error("Lien de téléchargement refusé.");
      window.location.assign(data.url);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Téléchargement impossible.");
    } finally {
      setDownloading(false);
    }
  }

  if (ticket === null) return <Alert tone="error">Billet introuvable.</Alert>;
  if (ticket === undefined) {
    return error ? <Alert tone="error">{error}</Alert> : <div className="h-[32rem] animate-pulse rounded-2xl bg-soft" />;
  }

  const valid = ticket.status === "VALID";

  return (
    <div className="flex flex-col gap-6">
      <article className="overflow-hidden rounded-3xl border-2 border-brand">
        <header className="on-brand flex flex-col gap-1 bg-brand px-6 py-5">
          <span className="text-xs font-semibold tracking-widest opacity-80">BILLET NOMINATIF · {ticket.category}</span>
          <h1 className="text-2xl font-semibold">{ticket.event?.title}</h1>
          {ticket.event ? (
            <p className="text-sm opacity-90 first-letter:uppercase">
              {formatDateTime(ticket.event.starts_at)}
              {ticket.event.venue ? ` · ${ticket.event.venue.name}, ${ticket.event.venue.city}` : ""}
            </p>
          ) : null}
        </header>

        <div className="flex flex-col items-center gap-4 px-6 py-6">
          <p className="text-xl font-semibold">{ticket.attendee_name}</p>
          {valid ? (
            // Servi par l'API avec le cookie de session, jamais mis en cache (Cache-Control: no-store)
            // eslint-disable-next-line @next/next/no-img-element
            <img
              src={`${API_PREFIX}/tickets/${ticket.uuid}/qr`}
              alt={`QR Code du billet ${ticket.reference}`}
              width={280}
              height={280}
              className="size-72 rounded-xl bg-white p-2"
            />
          ) : (
            <div className="grid size-72 place-items-center rounded-xl bg-soft text-center text-muted">
              {ticket.status === "USED" && ticket.used_at
                ? `Utilisé le ${formatDateTime(ticket.used_at)}`
                : "Billet annulé"}
            </div>
          )}
          <p className="font-mono text-lg tracking-wider">{ticket.reference}</p>
          <dl className="grid w-full grid-cols-2 gap-2 text-sm">
            <dt className="text-muted">Commande</dt>
            <dd className="text-right">{ticket.order_reference}</dd>
            {ticket.event?.doors_open_at ? (
              <>
                <dt className="text-muted">Ouverture des portes</dt>
                <dd className="text-right">{formatTime(ticket.event.doors_open_at)}</dd>
              </>
            ) : null}
          </dl>
        </div>
      </article>

      {error ? <Alert tone="error">{error}</Alert> : null}

      {valid ? (
        <>
          <button type="button" className={buttonPrimary} onClick={download} disabled={downloading}>
            {downloading ? "Préparation…" : "Télécharger le PDF"}
          </button>
          <Alert>
            Ce QR Code ne permet qu’une seule entrée : ne le partagez pas et ne le publiez pas. Une pièce d’identité au
            nom du participant peut être demandée à l’entrée.
          </Alert>
        </>
      ) : null}

      <Link href="/billets" className="text-sm text-muted hover:text-foreground">
        ← Tous mes billets
      </Link>
    </div>
  );
}
