import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { buttonPrimary, buttonSecondary, inputClass } from "@/components/ui/styles";
import { EventCard } from "@/features/catalog/EventCard";
import { fetchPublic } from "@/lib/api-server";
import type { CursorPage, EventCategory, EventSummary } from "@/types/api";

export const metadata: Metadata = { title: "Événements" };

type SearchParams = PageProps<"/evenements">["searchParams"];

/** Seuls ces paramètres sont transmis à l'API. */
const FILTERS = ["q", "city", "category", "from", "cursor", "periode"] as const;

async function readFilters(searchParams: SearchParams) {
  const raw = await searchParams;
  const filters: Partial<Record<(typeof FILTERS)[number], string>> = {};
  for (const key of FILTERS) {
    const value = raw[key];
    if (typeof value === "string" && value.trim() !== "") filters[key] = value.trim().slice(0, 200);
  }
  return filters;
}

export default function Page({ searchParams }: PageProps<"/evenements">) {
  return (
    <main className="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
      <div className="mb-8 flex flex-col gap-2">
        <h1 className="text-3xl font-semibold tracking-tight">Événements</h1>
        <p className="text-muted">Concerts, conférences, sport : réservez des billets nominatifs et infalsifiables.</p>
      </div>

      <Suspense fallback={<div className="mb-8 h-24 animate-pulse rounded-2xl bg-soft" />}>
        <Filters searchParams={searchParams} />
      </Suspense>

      <Suspense fallback={null}>
        <PeriodTabs searchParams={searchParams} />
      </Suspense>

      <Suspense fallback={<ResultsSkeleton />}>
        <Results searchParams={searchParams} />
      </Suspense>
    </main>
  );
}

async function Filters({ searchParams }: { searchParams: SearchParams }) {
  const [filters, categories] = await Promise.all([
    readFilters(searchParams),
    fetchPublic<{ data: EventCategory[] }>("/event-categories").catch(() => null),
  ]);

  return (
    <form
      method="get"
      action="/evenements"
      role="search"
      className="mb-8 grid gap-3 rounded-2xl border border-line bg-soft p-4 sm:grid-cols-[2fr_1fr_1fr_1fr_auto]"
    >
      <input name="q" defaultValue={filters.q} placeholder="Rechercher un événement" aria-label="Recherche" className={inputClass} />
      <input name="city" defaultValue={filters.city} placeholder="Ville" aria-label="Ville" className={inputClass} />
      <select name="category" defaultValue={filters.category ?? ""} aria-label="Catégorie" className={inputClass}>
        <option value="">Toutes catégories</option>
        {categories?.data.map((c) => (
          <option key={c.slug} value={c.slug}>
            {c.name}
          </option>
        ))}
      </select>
      <input name="from" type="date" defaultValue={filters.from} aria-label="À partir du" className={inputClass} />
      <div className="flex gap-2">
        <button type="submit" className={buttonPrimary}>
          Filtrer
        </button>
        {Object.keys(filters).length > 0 ? (
          <Link href="/evenements" className={buttonSecondary}>
            Effacer
          </Link>
        ) : null}
      </div>
    </form>
  );
}

/** À venir (en cours compris) ou passés : les événements terminés restent consultables. */
async function PeriodTabs({ searchParams }: { searchParams: SearchParams }) {
  const filters = await readFilters(searchParams);
  const past = filters.periode === "passes";
  // Changer d'onglet repart de la première page
  const { q, city, category, from } = filters;
  const rest = Object.fromEntries(Object.entries({ q, city, category, from }).filter(([, v]) => v !== undefined)) as Record<string, string>;
  const tab = (active: boolean) =>
    `rounded-md px-3 py-1.5 text-sm font-medium ${active ? "bg-navy text-white" : "text-muted hover:text-foreground"}`;

  return (
    <nav aria-label="Période" className="mb-6 flex gap-2">
      <Link href={`/evenements?${new URLSearchParams(rest)}`} className={tab(!past)} aria-current={past ? undefined : "page"}>
        À venir
      </Link>
      <Link
        href={`/evenements?${new URLSearchParams({ ...rest, periode: "passes" })}`}
        className={tab(past)}
        aria-current={past ? "page" : undefined}
      >
        Passés
      </Link>
    </nav>
  );
}

async function Results({ searchParams }: { searchParams: SearchParams }) {
  const filters = await readFilters(searchParams);
  const query = new URLSearchParams({ ...filters, per_page: "12" });

  let page: CursorPage<EventSummary> | null;
  try {
    page = await fetchPublic<CursorPage<EventSummary>>(`/events?${query}`);
  } catch {
    return (
      <p role="alert" className="rounded-2xl border border-danger/40 bg-danger/10 p-6 text-danger">
        Le catalogue est momentanément indisponible. Réessayez dans un instant.
      </p>
    );
  }

  if (!page || page.data.length === 0) {
    return (
      <div className="rounded-2xl border border-dashed border-line p-12 text-center text-muted">
        Aucun événement ne correspond à votre recherche.
      </div>
    );
  }

  const { cursor, ...withoutCursor } = filters;
  const first = `/evenements?${new URLSearchParams(withoutCursor)}`;
  const next = page.meta.next_cursor
    ? `/evenements?${new URLSearchParams({ ...withoutCursor, cursor: page.meta.next_cursor })}`
    : null;

  return (
    <>
      <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        {page.data.map((event) => (
          <EventCard key={event.uuid} event={event} />
        ))}
      </div>
      <nav aria-label="Pagination" className="mt-8 flex justify-center gap-3">
        {cursor ? (
          <Link href={first} className={buttonSecondary}>
            Retour au début
          </Link>
        ) : null}
        {next ? (
          <Link href={next} className={buttonSecondary}>
            Événements suivants →
          </Link>
        ) : null}
      </nav>
    </>
  );
}

function ResultsSkeleton() {
  return (
    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3" aria-busy="true" aria-label="Chargement des événements">
      {Array.from({ length: 6 }, (_, i) => (
        <div key={i} className="h-52 animate-pulse rounded-2xl bg-soft" />
      ))}
    </div>
  );
}
