"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { Suspense, useState } from "react";
import { buttonGhost, buttonPrimary, buttonSecondary } from "@/components/ui/styles";
import { isApprovedOrganizer, needsMfaSetup, useAuth } from "@/features/auth/AuthProvider";
import { NotificationBell } from "@/features/notifications/NotificationBell";

const navLink = (active: boolean) =>
  `rounded-md px-3 py-2 text-sm font-medium transition-colors ${
    active ? "bg-soft text-foreground" : "text-muted hover:text-foreground"
  }`;

type NavProps = { organizer: boolean; controller: boolean; signedIn: boolean; pathname: string };

function NavLinks({ organizer, controller, signedIn, pathname }: NavProps) {
  return (
    <nav aria-label="Navigation principale" className="flex items-center gap-1">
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
      ) : null}
    </nav>
  );
}

function ActiveNavLinks(props: Omit<NavProps, "pathname">) {
  return <NavLinks {...props} pathname={usePathname()} />;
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
    <header className="sticky top-0 z-20 border-b border-line bg-background/90 backdrop-blur">
      <div className="mx-auto flex h-16 w-full max-w-6xl items-center gap-4 px-4 sm:px-6">
        <Link href="/" className="flex items-center gap-2 font-semibold tracking-tight">
          <span aria-hidden className="on-brand grid size-8 place-items-center rounded-lg bg-brand text-xs font-bold">
            ES
          </span>
          <span className="hidden sm:inline">EVENT SECURE</span>
        </Link>

        {/* L'URL courante n'est connue qu'à la requête : le reste du header reste statique */}
        <Suspense fallback={<NavLinks organizer={organizer} controller={controller} signedIn={!!user} pathname="" />}>
          <ActiveNavLinks organizer={organizer} controller={controller} signedIn={!!user} />
        </Suspense>

        <div className="ml-auto flex items-center gap-2">
          {user === undefined ? (
            // Session en cours de vérification : on réserve la place sans clignotement
            <span className="h-9 w-40 animate-pulse rounded-lg bg-soft" aria-hidden />
          ) : user === null ? (
            <>
              <Link href="/connexion" className={buttonGhost}>
                Connexion
              </Link>
              <Link href="/inscription" className={buttonPrimary}>
                Créer un compte
              </Link>
            </>
          ) : (
            <>
              {organizer ? (
                <Link href="/organizer/evenements/nouveau" className={buttonPrimary}>
                  <span aria-hidden>+</span> Créer un événement
                </Link>
              ) : null}
              <NotificationBell />
              <Link
                href="/compte/securite"
                className="hidden max-w-44 items-center gap-1.5 truncate text-sm text-muted hover:text-foreground md:inline-flex"
                title={`${user.email} · Sécurité du compte`}
              >
                {needsMfaSetup(user) ? (
                  <span className="size-2 shrink-0 rounded-full bg-danger" aria-label="Double authentification à activer" />
                ) : null}
                {user.name}
              </Link>
              <button type="button" onClick={handleLogout} disabled={leaving} className={buttonSecondary}>
                {leaving ? "Déconnexion…" : "Déconnexion"}
              </button>
            </>
          )}
        </div>
      </div>
    </header>
  );
}
