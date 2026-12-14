import Link from "next/link";
import { formatMoney, formatShortDate, formatTime } from "@/lib/format";
import type { EventSummary, TicketType } from "@/types/api";

/** Prix d'appel : le moins cher de chaque devise (CDF et USD ne s'additionnent jamais). */
function startingPrices(types: TicketType[] = []): string {
  const cheapest = new Map<string, TicketType>();
  for (const type of types) {
    const current = cheapest.get(type.currency);
    if (!current || type.price < current.price) cheapest.set(type.currency, type);
  }
  return [...cheapest.values()].map((t) => formatMoney(t.price, t.currency)).join(" · ");
}

export function EventCard({ event }: { event: EventSummary }) {
  const prices = startingPrices(event.ticket_types);
  const soldOut = (event.ticket_types ?? []).every((t) => t.available === 0);

  return (
    <article className="group relative flex flex-col overflow-hidden rounded-2xl border border-line bg-background transition-shadow hover:shadow-md">
      <div className="flex items-center gap-3 bg-brand px-5 py-4">
        <div className="on-brand flex flex-col leading-tight">
          <span className="text-2xl font-bold">{formatShortDate(event.starts_at)}</span>
          <span className="text-xs opacity-80">{formatTime(event.starts_at)}</span>
        </div>
        {event.category ? (
          <span className="ml-auto rounded-full bg-lime px-2.5 py-0.5 text-xs font-medium text-foreground">
            {event.category.name}
          </span>
        ) : null}
      </div>
      <div className="flex flex-1 flex-col gap-2 p-5">
        <h2 className="text-lg font-semibold leading-snug">
          <Link href={`/evenements/${event.uuid}`} className="after:absolute after:inset-0 focus-visible:outline-none">
            {event.title}
          </Link>
        </h2>
        {event.venue ? (
          <p className="text-sm text-muted">
            {event.venue.name} · {event.venue.city}
          </p>
        ) : null}
        <p className="mt-auto pt-3 text-sm font-medium">
          {soldOut ? <span className="text-danger">Complet</span> : prices ? <>À partir de {prices}</> : null}
        </p>
      </div>
    </article>
  );
}
