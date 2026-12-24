import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { RequireOrganizer } from "@/features/auth/RequireOrganizer";
import { TicketManager } from "@/features/catalog/TicketManager";

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export const metadata: Metadata = { title: "Billets de l’événement" };

export default function Page({ params }: PageProps<"/organizer/evenements/[uuid]/billets">) {
  return (
    <main className="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
      <Link href="/organizer" className="text-sm text-muted hover:text-foreground">
        ← Mes événements
      </Link>
      <h1 className="mb-6 mt-4 text-3xl font-semibold tracking-tight">Billets</h1>
      <Suspense fallback={<div className="h-64 animate-pulse rounded-2xl bg-soft" />}>
        <Manager params={params} />
      </Suspense>
    </main>
  );
}

async function Manager({ params }: { params: PageProps<"/organizer/evenements/[uuid]/billets">["params"] }) {
  const { uuid } = await params;
  if (!UUID.test(uuid)) notFound();

  return (
    <RequireOrganizer>
      <TicketManager eventUuid={uuid} />
    </RequireOrganizer>
  );
}
