"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect } from "react";
import { Alert } from "@/components/ui/Alert";
import { isApprovedOrganizer, needsMfaSetup, useAuth } from "@/features/auth/AuthProvider";

/**
 * Garde d'affichage pour l'espace organisateur. Ce n'est pas une protection :
 * l'API refuse de toute façon (401/403) une requête sans le bon rôle.
 */
export function RequireOrganizer({ children }: { children: React.ReactNode }) {
  const { user } = useAuth();
  const router = useRouter();
  const pathname = usePathname();

  useEffect(() => {
    if (user === null) router.replace(`/connexion?next=${encodeURIComponent(pathname)}`);
  }, [user, router, pathname]);

  if (user === undefined || user === null) {
    return <div className="h-96 animate-pulse rounded-2xl bg-soft" aria-busy="true" />;
  }

  if (needsMfaSetup(user)) {
    return (
      <Alert tone="error">
        La double authentification est obligatoire pour l&apos;espace organisateur.{" "}
        <Link href="/compte/securite?obligatoire=1" className="font-medium underline">
          L&apos;activer maintenant
        </Link>
      </Alert>
    );
  }

  if (!isApprovedOrganizer(user)) {
    return (
      <Alert tone="info">
        {user.organizer?.status === "PENDING"
          ? "Votre demande d'organisateur est en cours d'examen par un administrateur."
          : "Cet espace est réservé aux organisateurs validés."}{" "}
        <Link href="/evenements" className="font-medium underline">
          Voir les événements
        </Link>
      </Alert>
    );
  }

  return <>{children}</>;
}
