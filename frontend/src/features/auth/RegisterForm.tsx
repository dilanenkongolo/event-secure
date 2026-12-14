"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary } from "@/components/ui/styles";
import { useAuth } from "@/features/auth/AuthProvider";
import { api, ApiError } from "@/lib/api-client";
import type { Resource, User } from "@/types/api";

/** Mêmes règles que l'API (vérification côté serveur dans tous les cas). */
function passwordProblem(password: string): string | undefined {
  if (password.length < 12) return "Au moins 12 caractères.";
  if (!/[a-z]/.test(password) || !/[A-Z]/.test(password)) return "Mélangez majuscules et minuscules.";
  if (!/\d/.test(password)) return "Ajoutez au moins un chiffre.";
  return undefined;
}

export function RegisterForm() {
  const router = useRouter();
  const { setUser } = useAuth();
  const [error, setError] = useState<ApiError | null>(null);
  const [localErrors, setLocalErrors] = useState<Record<string, string>>({});
  const [pending, setPending] = useState(false);

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const password = String(form.get("password") ?? "");
    const confirmation = String(form.get("password_confirmation") ?? "");

    const problems: Record<string, string> = {};
    const weak = passwordProblem(password);
    if (weak) problems.password = weak;
    if (password !== confirmation) problems.password_confirmation = "Les deux mots de passe diffèrent.";
    setLocalErrors(problems);
    if (Object.keys(problems).length > 0) return;

    setPending(true);
    setError(null);

    try {
      const { data: user } = await api<Resource<User>>("/auth/register", {
        method: "POST",
        body: {
          name: form.get("name"),
          email: form.get("email"),
          phone: form.get("phone"),
          password,
          password_confirmation: confirmation,
        },
      });
      setUser(user);
      router.push("/evenements");
      router.refresh();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError(0, "Inscription impossible : vérifiez votre réseau."));
      setPending(false);
    }
  }

  const fieldError = (name: string) => localErrors[name] ?? error?.field(name);
  const hasFieldErrors = error && Object.keys(error.errors).length > 0;

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4" noValidate>
      {error && !hasFieldErrors ? <Alert tone="error">{error.message}</Alert> : null}

      <Field label="Nom complet" name="name" autoComplete="name" required error={fieldError("name")} />
      <Field label="Adresse e-mail" name="email" type="email" autoComplete="email" required error={fieldError("email")} />
      <Field
        label="Téléphone"
        name="phone"
        type="tel"
        autoComplete="tel"
        placeholder="+243 81 234 5678"
        required
        hint="Format congolais : +243 ou 0 suivi de 9 chiffres."
        error={fieldError("phone")}
      />
      <Field
        label="Mot de passe"
        name="password"
        type="password"
        autoComplete="new-password"
        required
        hint="12 caractères minimum, majuscules, minuscules et chiffres. Les mots de passe ayant fuité sont refusés."
        error={fieldError("password")}
      />
      <Field
        label="Confirmer le mot de passe"
        name="password_confirmation"
        type="password"
        autoComplete="new-password"
        required
        error={fieldError("password_confirmation")}
      />

      <button type="submit" className={buttonPrimary} disabled={pending}>
        {pending ? "Création du compte…" : "Créer mon compte"}
      </button>

      <p className="text-center text-sm text-muted">
        Déjà inscrit ?{" "}
        <Link href="/connexion" className="font-medium text-brand hover:underline">
          Se connecter
        </Link>
      </p>
    </form>
  );
}
