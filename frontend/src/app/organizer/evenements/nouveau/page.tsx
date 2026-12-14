import type { Metadata } from "next";
import Link from "next/link";
import { RequireOrganizer } from "@/features/auth/RequireOrganizer";
import { CreateEventForm } from "@/features/catalog/CreateEventForm";

export const metadata: Metadata = { title: "Créer un événement" };

export default function Page() {
  return (
    <main className="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
      <Link href="/organizer" className="text-sm text-muted hover:text-foreground">
        ← Mes événements
      </Link>
      <h1 className="mt-4 mb-2 text-3xl font-semibold tracking-tight">Créer un événement</h1>
      <p className="mb-8 text-muted">
        L&apos;événement est d&apos;abord enregistré en brouillon ; il apparaît dans le catalogue une fois publié.
      </p>
      <RequireOrganizer>
        <CreateEventForm />
      </RequireOrganizer>
    </main>
  );
}
