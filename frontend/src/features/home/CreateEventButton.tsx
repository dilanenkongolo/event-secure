"use client";

import Link from "next/link";
import { createEventHref, PlusIcon } from "@/components/layout/SiteHeader";
import { useAuth } from "@/features/auth/AuthProvider";

/** Grand bouton vert du bandeau d'accueil ; sa destination dépend de la session. */
export function CreateEventButton() {
  const { user } = useAuth();

  return (
    <Link
      href={createEventHref(user)}
      className="inline-flex min-h-14 items-center gap-2.5 rounded-xl bg-[#0e7c55] px-7 text-lg font-bold text-white shadow-[0_8px_24px_rgba(14,124,85,0.45)] transition-colors hover:bg-[#0a5f41] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
    >
      <PlusIcon className="size-5" />
      Créer mon événement
    </Link>
  );
}
