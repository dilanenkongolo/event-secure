import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { buttonPrimary } from "@/components/ui/styles";
import { RequireOrganizer } from "@/features/auth/RequireOrganizer";
import { BillingCard } from "@/features/catalog/BillingCard";
import { CustomContractCard } from "@/features/catalog/CustomContractCard";
import { OrganizerEventList } from "@/features/catalog/OrganizerEventList";

export const metadata: Metadata = { title: "Mes événements" };

export default function Page() {
  return (
    <main className="mx-auto w-full max-w-5xl px-4 py-10 sm:px-6">
      <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="text-3xl font-semibold tracking-tight">Mes événements</h1>
          <p className="text-muted">Brouillons, événements publiés et ventes.</p>
        </div>
        <Link href="/organizer/evenements/nouveau" className={buttonPrimary}>
          + Créer un événement
        </Link>
      </div>
      <RequireOrganizer>
        {/* La liste lit les messages de retour dans l'URL (useSearchParams) */}
        <Suspense fallback={<div className="h-48 animate-pulse rounded-2xl bg-soft" />}>
          <OrganizerEventList />
        </Suspense>
        {/* Retour de la page de paiement d'un frais (useSearchParams) */}
        <Suspense fallback={null}>
          <BillingCard />
        </Suspense>
        <CustomContractCard />
      </RequireOrganizer>
    </main>
  );
}
