"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { api } from "@/lib/api-client";
import type { Resource, User } from "@/types/api";

type AuthState = {
  /** undefined : session en cours de vérification ; null : visiteur. */
  user: User | null | undefined;
  setUser: (user: User | null) => void;
  refresh: () => Promise<void>;
  logout: () => Promise<void>;
};

const AuthContext = createContext<AuthState | null>(null);

async function fetchCurrentUser(): Promise<User | null> {
  try {
    return (await api<Resource<User>>("/auth/me")).data;
  } catch {
    // 401 (visiteur) ou API injoignable : on affiche l'interface visiteur
    return null;
  }
}

/**
 * État de session côté navigateur. La source de vérité reste l'API :
 * ce contexte sert à l'affichage, chaque route protégée est revérifiée par Laravel.
 */
export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<User | null | undefined>(undefined);

  const refresh = useCallback(async () => {
    setUser(await fetchCurrentUser());
  }, []);

  const logout = useCallback(async () => {
    try {
      await api("/auth/logout", { method: "POST" });
    } finally {
      setUser(null);
    }
  }, []);

  useEffect(() => {
    // Synchronisation avec un système externe (la session côté API) au montage
    let cancelled = false;
    fetchCurrentUser().then((current) => {
      if (!cancelled) setUser(current);
    });
    return () => {
      cancelled = true;
    };
  }, []);

  const value = useMemo(() => ({ user, setUser, refresh, logout }), [user, refresh, logout]);

  return <AuthContext value={value}>{children}</AuthContext>;
}

export function useAuth(): AuthState {
  const context = useContext(AuthContext);
  if (!context) throw new Error("useAuth doit être utilisé dans <AuthProvider>.");
  return context;
}

export function isApprovedOrganizer(user: User | null | undefined): boolean {
  return !!user && user.roles.includes("organizer") && user.organizer?.status === "APPROVED";
}

/** Rôle à privilèges sans MFA : l'activation passe avant tout le reste. */
export function needsMfaSetup(user: User | null | undefined): boolean {
  return !!user && user.mfa_required && !user.mfa_enabled;
}

/** Page d'arrivée après connexion, selon le rôle. */
export function homeFor(user: User): string {
  if (needsMfaSetup(user)) return "/compte/securite?obligatoire=1";
  if (user.roles.includes("organizer")) return "/organizer";
  if (user.roles.includes("admin")) return "/admin";
  if (user.roles.includes("controller")) return "/controle";
  return "/evenements";
}
