"use client";

import { usePathname, useRouter } from "next/navigation";
import { useEffect } from "react";
import { useAuth } from "@/features/auth/AuthProvider";

/** Renvoie l'utilisateur ; un visiteur non connecté est envoyé vers la connexion. */
export function useSignedIn() {
  const { user } = useAuth();
  const router = useRouter();
  const pathname = usePathname();

  useEffect(() => {
    if (user === null) router.replace(`/connexion?next=${encodeURIComponent(pathname)}`);
  }, [user, router, pathname]);

  return user;
}
