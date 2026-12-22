"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { Suspense, useState } from "react";
import { Logo } from "@/components/layout/Logo";
import { createEventCta } from "@/components/ui/styles";
import { isApprovedOrganizer, needsMfaSetup, useAuth } from "@/features/auth/AuthProvider";
import { NotificationBell } from "@/features/notifications/NotificationBell";
import type { User } from "@/types/api";

/** En-tête marine : liens clairs, lien actif sur fond légèrement éclairci. */
const navLink = (active: boolean) =>
  `rounded-md px-3 py-2 text-sm font-medium transition-colors ${
    active ? "bg-white/10 text-white" : "text-slate-300 hover:text-white"
  }`;

const onNavy =
  "inline-flex items-center justify-center rounded-lg px-3.5 py-2 text-sm font-semibold transition-colors " +
  "focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:opacity-60";

type NavProps = { organizer: boolean; controller: boolean; signedIn: boolean; pathname: string };

function NavLinks({ organizer, controller, signedIn, pathname }: NavProps) {
  return (
    <nav aria-label="Navigation principale" className="flex min-w-0 items-center gap-1 overflow-x-auto">
      <Link href="/evenements" className={navLink(pathname.startsWith("/evenements"))}>
        Événements
      </Link>
      {signedIn ? (
        <Link href="/commandes" className={navLink(pathname.startsWith("/commandes"))}>
          Mes commandes
        </Link>
      ) : null}
      {signedIn ? (
        <Link href="/billets" className={navLink(pathname.startsWith("/billets"))}>
          Mes billets
        </Link>
      ) : null}
      {controller ? (
        <Link href="/controle" className={navLink(pathname.startsWith("/controle"))}>
          Contrôle
        </Link>
      ) : null}
      {organizer ? (
        <Link href="/organizer" className={navLink(pathname === "/organizer")}>
          Mes événements
        </Link>
      ) : (
        <Link href="/#tarifs" className={navLink(false)}>
          Tarifs
        </Link>
      )}
    </nav>
  );
}

function ActiveNavLinks(props: Omit<NavProps, "pathname">) {
  return <NavLinks {...props} pathname={usePathname()} />;
}

/**
 * Destination du bouton « Créer mon événement » : le formulaire pour un organisateur validé,
 * l'inscription pour un visiteur, l'espace organisateur (qui explique la suite) pour les autres.
 */
export function createEventHref(user: User | null | undefined): string {
  if (!user) return "/inscription";
  return isApprovedOrganizer(user) ? "/organizer/evenements/nouveau" : "/organizer";
}

export function SiteHeader() {
  const { user, logout } = useAuth();
  const router = useRouter();
  const [leaving, setLeaving] = useState(false);

  async function handleLogout() {
    setLeaving(true);
    try {
      await logout();
      router.push("/");
      router.refresh();
    } finally {
      setLeaving(false);
    }
  }

  const organizer = isApprovedOrganizer(user);
  const controller = !!user && user.roles.includes("controller");

  return (
    <header className="sticky top-0 z-20 border-b border-navy-line bg-navy">
      <div className="mx-auto flex h-16 w-full max-w-6xl items-center gap-4 px-4 sm:px-6">
        <Link href="/" aria-label="EVENT SECURE, accueil" className="rounded-md focus-visible:outline-2 focus-visible:outline-white">
          <Logo compact />
        </Link>

        {/* L'URL courante n'est connue qu'à la requête : le reste du header reste statique */}
        <Suspense fallback={<NavLinks organizer={organizer} controller={controller} signedIn={!!user} pathname="" />}>
          <ActiveNavLinks organizer={organizer} controller={controller} signedIn={!!user} />
        </Suspense>

        <div className="ml-auto flex items-center gap-2">
          {user === undefined ? (
            // Session en cours de vérification : on réserve la place sans clignotement
            <span className="h-9 w-48 animate-pulse rounded-lg bg-navy-soft" aria-hidden />
          ) : (
            <>
              <Link href={createEventHref(user)} className={`${createEventCta} hidden sm:inline-flex`}>
                <PlusIcon />
                Créer mon événement
              </Link>
              {user === null ? (
                <Link href="/connexion" className={`${onNavy} border border-slate-500 text-white hover:bg-white/10`}>
                  Se connecter
                </Link>
              ) : (
                <>
                  <NotificationBell />
                  <Link
                    href="/compte/securite"
                    className="hidden max-w-44 items-center gap-1.5 truncate text-sm text-slate-300 hover:text-white md:inline-flex"
                    title={`${user.email} · Sécurité du compte`}
                  >
                    {needsMfaSetup(user) ? (
                      <span className="size-2 shrink-0 rounded-full bg-red-400" aria-label="Double authentification à activer" />
                    ) : null}
                    {user.name}
                  </Link>
                  <button
                    type="button"
                    onClick={handleLogout}
                    disabled={leaving}
                    className={`${onNavy} text-slate-300 hover:bg-white/10 hover:text-white`}
                  >
                    {leaving ? "Déconnexion…" : "Déconnexion"}
                  </button>
                </>
              )}
            </>
          )}
        </div>
      </div>
    </header>
  );
}

export function PlusIcon({ className = "size-4" }: { className?: string }) {
  return (
    <svg aria-hidden viewBox="0 0 24 24" className={className} fill="none" stroke="currentColor" strokeWidth={2.6} strokeLinecap="round">
      <path d="M12 5v14M5 12h14" />
    </svg>
  );
}
