"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary } from "@/components/ui/styles";
import { homeFor, needsMfaSetup, useAuth } from "@/features/auth/AuthProvider";
import { api, ApiError } from "@/lib/api-client";
import { safeInternalPath } from "@/lib/format";
import type { LoginResponse } from "@/types/api";

export function LoginForm() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const { setUser } = useAuth();
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setPending(true);
    setError(null);

    try {
      const response = await api<LoginResponse>("/auth/login", {
        method: "POST",
        body: {
          email: form.get("email"),
          password: form.get("password"),
          remember: form.get("remember") === "on",
        },
      });

      const next = searchParams.get("next");

      if ("mfa_required" in response) {
        // Mot de passe correct : la session ne s'ouvrira qu'après le code à 6 chiffres
        router.push(next ? `/mfa?next=${encodeURIComponent(next)}` : "/mfa");
        return;
      }

      const user = response.data;
      setUser(user);
      // Un rôle à privilèges sans MFA est d'abord envoyé vers l'activation
      router.push(needsMfaSetup(user) ? homeFor(user) : safeInternalPath(next, homeFor(user)));
      router.refresh();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError(0, "Connexion impossible : vérifiez votre réseau."));
      setPending(false);
    }
  }

  // Les erreurs de l'API sont rattachées à « email » : on les affiche en tête, message générique
  const message = error?.field("email") ?? error?.message;

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4" noValidate>
      {message ? <Alert tone="error">{message}</Alert> : null}

      <Field label="Adresse e-mail" name="email" type="email" autoComplete="email" required autoFocus />
      <Field
        label="Mot de passe"
        name="password"
        type="password"
        autoComplete="current-password"
        required
        error={error?.field("password")}
      />

      <label className="flex items-center gap-2 text-sm text-muted">
        <input type="checkbox" name="remember" className="size-4 accent-brand" />
        Rester connecté sur cet appareil
      </label>

      <button type="submit" className={buttonPrimary} disabled={pending}>
        {pending ? "Connexion…" : "Se connecter"}
      </button>

      <p className="text-center text-sm text-muted">
        Pas encore de compte ?{" "}
        <Link href="/inscription" className="font-medium text-brand hover:underline">
          Créer un compte
        </Link>
      </p>
    </form>
  );
}
