import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { EventCard } from "@/features/catalog/EventCard";
import { CustomOfferBanner } from "@/features/contact/CustomOfferBanner";
import { CreateEventButton } from "@/features/home/CreateEventButton";
import { TicketPreview } from "@/features/home/TicketPreview";
import { planPrice, planUnit } from "@/features/home/plans";
import { fetchPublic } from "@/lib/api-server";
import type { CursorPage, EventSummary, Plan } from "@/types/api";

export const metadata: Metadata = { title: "Accueil" };

const CHECK = "M5 12l5 5 9-10";

const GUARANTEES = [
  {
    icon: "M12 2l8 3v6c0 5-3.4 9.3-8 11-4.6-1.7-8-6-8-11V5l8-3zM9 12l2 2 4-4",
    title: "Billet infalsifiable",
    text: "Chaque QR code porte une signature cryptographique. Un faux billet est rejeté à la seconde.",
  },
  {
    icon: "M9 12l2 2 4-4M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z",
    title: "Une seule entrée",
    text: "Dès qu'un billet est validé, il ne peut plus servir. Même si deux agents le scannent en même temps.",
  },
  {
    icon: "M3 7h18v10H3zM3 11h18M7 15h3",
    title: "Paiement vérifié",
    text: "Vos billets ne sont émis qu'après confirmation du paiement par nos serveurs auprès de CinetPay.",
  },
  {
    icon: "M4 5h16v14H4zM8 10a2 2 0 1 0 4 0 2 2 0 0 0-4 0M7 16c1-2 5-2 6 0M15 10h3M15 13h3",
    title: "Identité contrôlée",
    text: "Le billet est à votre nom. À l'entrée, il n'est validé qu'après vérification de votre pièce d'identité.",
  },
];

const STEPS = [
  {
    title: "Choisissez vos places",
    text: "Indiquez le nom de chaque participant. Vos places sont réservées pendant 10 minutes.",
  },
  {
    title: "Payez comme vous voulez",
    text: "Orange Money, Airtel Money, M-Pesa, Afrimoney, Visa ou Mastercard. Nous ne conservons aucune donnée de carte.",
  },
  {
    title: "Présentez votre billet",
    text: "Reçu par e-mail et SMS. À l'entrée, l'agent scanne le QR code et vérifie votre pièce d'identité.",
  },
];

function Check({ className = "size-4 text-[#4ade80]" }: { className?: string }) {
  return (
    <svg aria-hidden viewBox="0 0 24 24" className={`shrink-0 ${className}`} fill="none" stroke="currentColor" strokeWidth={2.5} strokeLinecap="round" strokeLinejoin="round">
      <path d={CHECK} />
    </svg>
  );
}

export default function Page() {
  return (
    <main className="flex flex-1 flex-col">
      <section className="bg-navy text-white">
        <div className="mx-auto flex w-full max-w-6xl flex-wrap items-center gap-14 px-4 pb-20 pt-16 sm:px-6">
          <div className="min-w-0 flex-[1_1_520px]">
            <p className="mb-4 text-sm font-medium text-[#86efac]">Billetterie sécurisée · République démocratique du Congo</p>
            <h1 className="text-4xl font-bold leading-[1.08] sm:text-5xl">Vos billets, vérifiés à chaque étape.</h1>
            <p className="mt-5 max-w-xl text-lg text-slate-300">
              Achetez en toute confiance : chaque billet est nominatif, protégé par un QR code signé et valable pour une
              seule entrée. Le paiement n&apos;est confirmé qu&apos;après vérification par nos serveurs.
            </p>

            <form
              method="get"
              action="/evenements"
              role="search"
              className="mt-8 flex max-w-2xl flex-wrap gap-2 rounded-xl bg-white p-2 text-slate-900"
            >
              <label className="flex min-w-0 flex-[1_1_220px] flex-col px-3 py-1.5">
                <span className="text-xs font-semibold text-slate-600">Événement</span>
                <input name="q" placeholder="Concert, match, conférence…" className="bg-transparent py-1 text-base outline-none placeholder:text-slate-500" />
              </label>
              <label className="flex min-w-0 flex-[1_1_140px] flex-col border-slate-200 px-3 py-1.5 sm:border-l">
                <span className="text-xs font-semibold text-slate-600">Ville</span>
                <input name="city" placeholder="Kinshasa" className="bg-transparent py-1 text-base outline-none placeholder:text-slate-500" />
              </label>
              <button
                type="submit"
                className="min-h-13 flex-none rounded-lg bg-[#0e7c55] px-6 font-semibold text-white hover:bg-[#0a5f41] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0e7c55]"
              >
                Rechercher
              </button>
            </form>

            <ul className="mt-7 flex flex-wrap gap-x-7 gap-y-3 text-sm text-slate-200">
              {["QR code signé", "Mobile Money et carte", "Billet à votre nom"].map((item) => (
                <li key={item} className="flex items-center gap-2">
                  <Check />
                  {item}
                </li>
              ))}
            </ul>

            <div className="mt-9 flex flex-wrap items-center gap-x-6 gap-y-4 border-t border-navy-line pt-7">
              <CreateEventButton />
              <p className="max-w-xs text-sm text-slate-300">
                Vous organisez ? Publiez votre événement et recevez votre part dès chaque vente.
              </p>
            </div>
          </div>
          <div className="flex min-w-0 flex-[0_1_400px] justify-center">
            <TicketPreview />
          </div>
        </div>
      </section>

      <Suspense fallback={<FeaturedSkeleton />}>
        <Featured />
      </Suspense>

      <Suspense fallback={null}>
        <PastEvents />
      </Suspense>

      <section id="garanties" className="mx-auto w-full max-w-6xl scroll-mt-20 px-4 py-20 sm:px-6">
        <h2 className="max-w-3xl text-3xl font-bold leading-tight">
          Un billet acheté ici ne peut être ni copié, ni falsifié, ni utilisé deux fois.
        </h2>
        <div className="mt-10 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
          {GUARANTEES.map((g) => (
            <div key={g.title} className="border-t-2 border-foreground pt-5">
              <svg aria-hidden viewBox="0 0 24 24" className="size-7 text-brand" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                <path d={g.icon} />
              </svg>
              <h3 className="mt-3 text-lg font-semibold">{g.title}</h3>
              <p className="mt-2 text-sm text-muted">{g.text}</p>
            </div>
          ))}
        </div>
      </section>

      <section className="border-y border-line bg-soft">
        <div className="mx-auto w-full max-w-6xl px-4 py-20 sm:px-6">
          <h2 className="text-3xl font-bold leading-tight">Trois étapes, aucune surprise</h2>
          <ol className="mt-9 grid gap-6 md:grid-cols-3">
            {STEPS.map((s, i) => (
              <li key={s.title} className="rounded-xl border border-line bg-background p-7">
                <p className="font-heading text-sm font-bold text-brand">Étape {i + 1}</p>
                <h3 className="mt-1.5 text-xl font-semibold">{s.title}</h3>
                <p className="mt-2 text-sm text-muted">{s.text}</p>
              </li>
            ))}
          </ol>
        </div>
      </section>

      <section id="tarifs" className="mx-auto w-full max-w-6xl scroll-mt-20 px-4 py-20 sm:px-6">
        <h2 className="text-3xl font-bold leading-tight">Organisateurs : une formule pour chaque taille d&apos;événement</h2>
        <p className="mt-3 max-w-2xl text-muted">
          Votre part vous est versée au moment même où le client paie. La commission de la plateforme est prélevée
          automatiquement.
        </p>
        <Suspense fallback={null}>
          <Plans />
        </Suspense>
        <Suspense fallback={null}>
          <CustomOfferBanner />
        </Suspense>
      </section>
    </main>
  );
}

/**
 * Formules organisateur, telles que réglées par l'administrateur (module M12).
 * L'Abonnement est mis en avant (« Recommandé »). Sans réponse de l'API, la grille est absente.
 */
const RECOMMENDED = "SUBSCRIPTION";

async function Plans() {
  let plans: Plan[] = [];
  try {
    plans = (await fetchPublic<{ data: Plan[] }>("/plans"))?.data ?? [];
  } catch {
    return null;
  }
  if (plans.length === 0) return null;

  return (
    <div className="mt-9 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
      {plans.map((p) => (
        <div
          key={p.code}
          className={`relative flex flex-col gap-2 rounded-xl p-7 ${p.code === RECOMMENDED ? "border-2 border-brand shadow-lg" : "border border-line"}`}
        >
          {p.code === RECOMMENDED ? (
            <span className="on-brand absolute -top-3 left-6 rounded-full bg-brand px-3 py-0.5 text-xs font-bold uppercase tracking-wide">
              Recommandé
            </span>
          ) : null}
          <h3 className="text-lg font-semibold">{p.name}</h3>
          <p className="font-heading text-3xl font-bold leading-tight">{planPrice(p)}</p>
          <p className="text-sm text-muted">{planUnit(p)}</p>
          <ul className="mb-4 mt-2 flex flex-col gap-2 border-t border-line pt-4 text-sm">
            {p.features.map((f) => (
              <li key={f} className="flex items-start gap-2">
                <Check className="mt-0.5 size-4 text-brand" />
                {f}
              </li>
            ))}
          </ul>
        </div>
      ))}
    </div>
  );
}

/**
 * « À la une » : les événements mis en avant (formules Premium et Abonnement). Tant qu'aucun ne l'est,
 * la section présente les prochains événements sans l'étiquette, pour ne jamais annoncer
 * une mise en avant qui n'existe pas.
 */
async function Featured() {
  let featured: EventSummary[] = [];
  let upcoming: EventSummary[] = [];
  try {
    featured = (await fetchPublic<CursorPage<EventSummary>>("/events?a_la_une=1&per_page=3"))?.data ?? [];
    if (featured.length === 0) {
      upcoming = (await fetchPublic<CursorPage<EventSummary>>("/events?per_page=3"))?.data ?? [];
    }
  } catch {
    return null;
  }

  const isFeatured = featured.length > 0;
  const shown = isFeatured ? featured : upcoming;
  if (shown.length === 0) return null;

  return (
    <section className="border-b border-line bg-soft">
      <div className="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6">
        <div className="mb-7 flex flex-wrap items-end justify-between gap-4">
          <div>
            <h2 className="text-3xl font-bold leading-tight">{isFeatured ? "À la une" : "Prochains événements"}</h2>
            <p className="mt-1.5 text-sm text-muted">
              {isFeatured ? "Événements mis en avant par leurs organisateurs." : "Les prochaines dates en vente sur EVENT SECURE."}
            </p>
          </div>
          <Link href="/evenements" className="font-semibold text-brand hover:underline">
            Voir tous les événements →
          </Link>
        </div>
        <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
          {shown.map((event) => (
            <EventCard key={event.uuid} event={event} featured={isFeatured} headingLevel="h3" />
          ))}
        </div>
      </div>
    </section>
  );
}

/**
 * « Événements déjà réalisés » : vitrine des événements passés, billetterie fermée (badge « Terminé »).
 * Absente tant qu'aucun événement n'a eu lieu.
 */
async function PastEvents() {
  let page: CursorPage<EventSummary> | null = null;
  try {
    page = await fetchPublic<CursorPage<EventSummary>>("/events?periode=passes&per_page=3");
  } catch {
    return null;
  }
  const events = page?.data ?? [];
  if (events.length === 0) return null;

  return (
    <section aria-labelledby="deja-realises" className="mx-auto w-full max-w-6xl px-4 pt-16 sm:px-6">
      <div className="mb-7 flex flex-wrap items-end justify-between gap-4">
        <div>
          <h2 id="deja-realises" className="text-3xl font-bold leading-tight">
            Événements déjà réalisés
          </h2>
          <p className="mt-1.5 text-sm text-muted">Ils ont vendu et contrôlé leurs billets avec EVENT SECURE.</p>
        </div>
        <Link href="/evenements?periode=passes" className="font-semibold text-brand hover:underline">
          Voir les événements passés →
        </Link>
      </div>
      <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
        {events.map((event) => (
          <EventCard key={event.uuid} event={event} headingLevel="h3" />
        ))}
      </div>
    </section>
  );
}

function FeaturedSkeleton() {
  return (
    <section className="border-b border-line bg-soft" aria-busy="true" aria-label="Chargement des événements">
      <div className="mx-auto grid w-full max-w-6xl gap-6 px-4 py-16 sm:px-6 md:grid-cols-2 lg:grid-cols-3">
        {Array.from({ length: 3 }, (_, i) => (
          <div key={i} className="h-64 animate-pulse rounded-xl bg-line/60" />
        ))}
      </div>
    </section>
  );
}
