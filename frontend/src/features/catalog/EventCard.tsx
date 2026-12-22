import Link from "next/link";
import { formatMoney, formatTime } from "@/lib/format";
import { TIME_ZONE } from "@/lib/config";
import type { EventSummary, TicketType } from "@/types/api";

const monthFormat = new Intl.DateTimeFormat("fr-FR", { timeZone: TIME_ZONE, month: "short" });
const dayFormat = new Intl.DateTimeFormat("fr-FR", { timeZone: TIME_ZONE, day: "2-digit" });

/** Prix d'appel : le moins cher de chaque devise (CDF et USD ne s'additionnent jamais). */
function startingPrices(types: TicketType[] = []): string {
  const cheapest = new Map<string, TicketType>();
  for (const type of types) {
    const current = cheapest.get(type.currency);
    if (!current || type.price < current.price) cheapest.set(type.currency, type);
  }
  return [...cheapest.values()].map((t) => formatMoney(t.price, t.currency)).join(" · ");
}

function DateBadge({ iso }: { iso: string }) {
  const date = new Date(iso);
  return (
    <div className="w-16 shrink-0 rounded-lg bg-white py-1.5 text-center text-navy">
      <p className="text-xs font-semibold uppercase text-[#0e7c55]">{monthFormat.format(date).replace(".", "")}</p>
      <p className="font-heading text-2xl font-bold leading-tight">{dayFormat.format(date)}</p>
    </div>
  );
}

/** Badge de fin de vente : « Terminé » après l'événement, « En cours » pendant. */
export function PhaseBadge({ phase }: { phase: EventSummary["phase"] }) {
  if (phase === "ENDED") {
    return <span className="ml-auto rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold text-slate-700">Terminé</span>;
  }
  if (phase === "ONGOING") {
    return <span className="ml-auto rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">En cours</span>;
  }
  return null;
}

function StarIcon() {
  return (
    <svg aria-hidden viewBox="0 0 24 24" className="size-3.5" fill="currentColor">
      <path d="M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.4 6.7 19.4l1.2-6L3.4 9.3l6-.7z" />
    </svg>
  );
}

/**
 * Carte d'événement du catalogue. `featured` : grande carte de la section « À la une »,
 * réservée aux événements mis en avant (formule Premium).
 */
export function EventCard({
  event,
  featured = false,
  headingLevel = "h2",
}: {
  event: EventSummary;
  featured?: boolean;
  /** Niveau du titre selon la page qui affiche la carte (h3 sous une section titrée en h2). */
  headingLevel?: "h2" | "h3";
}) {
  const Heading = headingLevel;
  const prices = startingPrices(event.ticket_types);
  const soldOut = (event.ticket_types ?? []).length > 0 && (event.ticket_types ?? []).every((t) => t.available === 0);
  const closed = !event.sales_open;

  return (
    <article
      className={`group relative flex flex-col overflow-hidden rounded-xl border border-line bg-background transition-shadow hover:shadow-md ${
        featured ? "shadow-sm" : ""
      }`}
    >
      <div className={`flex flex-col gap-4 bg-navy p-5 text-white ${featured ? "min-h-40 justify-between" : ""}`}>
        <div className="flex items-center justify-between gap-3">
          {featured ? (
            <span className="inline-flex items-center gap-1.5 rounded-full bg-[#0e7c55] px-3 py-1 text-xs font-semibold text-white">
              <StarIcon />À la une
            </span>
          ) : null}
          {event.category ? <span className="text-sm text-slate-300">{event.category.name}</span> : null}
          <PhaseBadge phase={event.phase} />
        </div>
        <div className="flex items-center gap-4">
          <DateBadge iso={event.starts_at} />
          <Heading className={`font-semibold leading-snug ${featured ? "text-xl" : "text-lg"}`}>
            <Link href={`/evenements/${event.uuid}`} className="after:absolute after:inset-0 focus-visible:outline-none">
              {event.title}
            </Link>
          </Heading>
        </div>
      </div>
      <div className="flex flex-1 flex-col gap-1 p-5">
        {event.venue ? (
          <p className="text-sm text-muted">
            {event.venue.name} · {event.venue.city} · {formatTime(event.starts_at)}
          </p>
        ) : null}
        <div className="mt-auto flex items-center justify-between gap-3 pt-4">
          <p className="text-sm">
            {closed ? (
              <span className="font-medium text-muted">Billetterie fermée</span>
            ) : soldOut ? (
              <span className="font-medium text-danger">Complet</span>
            ) : prices ? (
              <>
                À partir de <strong>{prices}</strong>
              </>
            ) : null}
          </p>
          {soldOut || closed ? null : (
            <span aria-hidden className="on-brand rounded-lg bg-brand px-3.5 py-2 text-sm font-semibold group-hover:bg-brand-hover">
              Réserver
            </span>
          )}
        </div>
      </div>
    </article>
  );
}
