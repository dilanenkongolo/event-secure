import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { RequireOrganizer } from "@/features/auth/RequireOrganizer";
import { AccessTeam } from "@/features/scan/AccessTeam";

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export const metadata: Metadata = { title: "Contrôle d’accès" };

export default function Page({ params }: PageProps<"/organizer/evenements/[uuid]/controle">) {
  return (
    <main className="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
      <Link href="/organizer" className="text-sm text-muted hover:text-foreground">
        ← Mes événements
      </Link>
      <h1 className="mb-6 mt-4 text-3xl font-semibold tracking-tight">Contrôle d’accès</h1>
      <Suspense fallback={<div className="h-64 animate-pulse rounded-2xl bg-soft" />}>
        <Team params={params} />
      </Suspense>
    </main>
  );
}

async function Team({ params }: { params: PageProps<"/organizer/evenements/[uuid]/controle">["params"] }) {
  const { uuid } = await params;
  if (!UUID.test(uuid)) notFound();

  return (
    <RequireOrganizer>
      <AccessTeam eventUuid={uuid} />
    </RequireOrganizer>
  );
}
