"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonPrimary } from "@/components/ui/styles";
import { useSignedIn } from "@/features/checkout/useSignedIn";
import { api } from "@/lib/api-client";
import { formatDateTime } from "@/lib/format";
import type { CursorPage, Ticket } from "@/types/api";

export function TicketList() {
  const user = useSignedIn();
  const [tickets, setTickets] = useState<Ticket[] | undefined>();
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!user) return;
    let cancelled = false;
    api<CursorPage<Ticket>>("/tickets")
      .then((page) => !cancelled && setTickets(page.data))
      .catch((e: Error) => !cancelled && setError(e.message));
    return () => {
      cancelled = true;
    };
  }, [user]);

  if (error) return <Alert tone="error">{error}</Alert>;
  if (tickets === undefined) return <div className="h-48 animate-pulse rounded-2xl bg-soft" />;

  if (tickets.length === 0) {
    return (
      <div className="flex flex-col items-start gap-4 rounded-2xl border border-line p-6">
        <p className="text-muted">
          Aucun billet pour l’instant. Ils apparaissent ici dès que votre paiement est confirmé.
        </p>
        <Link href="/evenements" className={buttonPrimary}>
          Voir les événements
        </Link>
      </div>
    );
  }

  return (
    <ul className="grid gap-4 sm:grid-cols-2">
      {tickets.map((ticket) => (
        <li key={ticket.uuid}>
          <Link
            href={`/billets/${ticket.uuid}`}
            className="flex h-full flex-col gap-2 rounded-2xl border border-line p-5 transition-colors hover:border-brand"
          >
            <div className="flex items-center gap-2">
              <span className="rounded-full bg-lime px-2.5 py-0.5 text-xs font-medium">{ticket.category}</span>
              {ticket.status === "USED" ? (
                <span className="rounded-full bg-soft px-2.5 py-0.5 text-xs text-muted">Utilisé</span>
              ) : null}
            </div>
            <span className="font-semibold">{ticket.event?.title}</span>
            {ticket.event ? (
              <span className="text-sm text-muted first-letter:uppercase">{formatDateTime(ticket.event.starts_at)}</span>
            ) : null}
            <span className="mt-auto pt-2 text-sm">
              {ticket.attendee_name} · <span className="font-mono text-muted">{ticket.reference}</span>
            </span>
          </Link>
        </li>
      ))}
    </ul>
  );
}
