import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { fetchPublic } from "@/lib/api-server";
import { formatDateTime, formatMoney, formatTime } from "@/lib/format";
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
        {event.category ? (
          <span className="w-fit rounded-full bg-lime px-3 py-1 text-xs font-medium">{event.category.name}</span>
        ) : null}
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
        <ul className="divide-y divide-line rounded-2xl border border-line">
          {(event.ticket_types ?? []).map((type) => (
            <li key={type.uuid} className="flex flex-wrap items-center gap-3 p-4">
              <div className="flex flex-col">
                <span className="font-medium">{type.name}</span>
                <span className="text-xs text-muted">
                  {type.available > 0 ? `${type.available} place(s) disponible(s)` : "Complet"} · {type.max_per_order} max. par commande
                </span>
              </div>
              <span className="ml-auto text-lg font-semibold">{formatMoney(type.price, type.currency)}</span>
            </li>
          ))}
        </ul>
        <p className="text-sm text-muted">La commande en ligne arrive avec le module de paiement.</p>
      </section>
    </article>
  );
}
