import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { Alert } from "@/components/ui/Alert";
import { PhaseBadge } from "@/features/catalog/EventCard";
import { TicketPicker } from "@/features/checkout/TicketPicker";
import { fetchPublic } from "@/lib/api-server";
import { formatDateTime, formatTime } from "@/lib/format";
import type { EventSummary, Resource } from "@/types/api";

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export const metadata: Metadata = { title: "Événement" };

export default function Page({ params }: PageProps<"/evenements/[uuid]">) {
  return (
    <main className="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
      <Link href="/evenements" className="text-sm text-muted hover:text-foreground">
        ← Tous les événements
      </Link>
      <Suspense fallback={<div className="mt-6 h-96 animate-pulse rounded-2xl bg-soft" />}>
        <EventDetail params={params} />
      </Suspense>
    </main>
  );
}

async function EventDetail({ params }: { params: PageProps<"/evenements/[uuid]">["params"] }) {
  const { uuid } = await params;
  // Identifiant mal formé : inutile d'interroger l'API
  if (!UUID.test(uuid)) notFound();

  const response = await fetchPublic<Resource<EventSummary>>(`/events/${uuid}`);
  if (!response) notFound();
  const event = response.data;

  return (
    <article className="mt-6 flex flex-col gap-8">
      <header className="flex flex-col gap-3">
        <div className="flex items-center gap-2">
          {event.category ? (
            <span className="w-fit rounded-full bg-lime px-3 py-1 text-xs font-medium">{event.category.name}</span>
          ) : null}
          <span className="flex">
            <PhaseBadge phase={event.phase} />
          </span>
        </div>
        <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">{event.title}</h1>
        <dl className="grid gap-2 text-sm text-muted sm:grid-cols-2">
          <div>
            <dt className="sr-only">Date</dt>
            <dd className="first-letter:uppercase">{formatDateTime(event.starts_at)}</dd>
          </div>
          {event.venue ? (
            <div>
              <dt className="sr-only">Lieu</dt>
              <dd>
                {event.venue.name}, {event.venue.address ? `${event.venue.address}, ` : ""}
                {event.venue.city}
              </dd>
            </div>
          ) : null}
          {event.doors_open_at ? (
            <div>
              <dt className="inline">Ouverture des portes : </dt>
              <dd className="inline">{formatTime(event.doors_open_at)}</dd>
            </div>
          ) : null}
          {event.organizer ? (
            <div>
              <dt className="inline">Organisé par : </dt>
              <dd className="inline">{event.organizer.company_name}</dd>
            </div>
          ) : null}
        </dl>
      </header>

      {event.description ? (
        // Texte brut échappé par React : aucune injection HTML possible
        <p className="whitespace-pre-line leading-relaxed">{event.description}</p>
      ) : null}

      <section aria-labelledby="billets" className="flex flex-col gap-3">
        <h2 id="billets" className="text-xl font-semibold">
          Billets
        </h2>
        {event.sales_open ? (
          <TicketPicker eventUuid={event.uuid} ticketTypes={event.ticket_types ?? []} />
        ) : (
          <Alert>
            {event.phase === "ENDED"
              ? "Cet événement est terminé : la billetterie est fermée."
              : "L’événement a commencé : la vente en ligne est close."}{" "}
            Vos billets restent disponibles dans{" "}
            <Link href="/billets" className="font-medium underline">
              Mes billets
            </Link>
            .
          </Alert>
        )}
      </section>
    </article>
  );
}
