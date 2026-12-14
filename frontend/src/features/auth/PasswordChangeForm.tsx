"use client";

import { useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary } from "@/components/ui/styles";
import { ApiError, api } from "@/lib/api-client";

const empty = { current_password: "", password: "", password_confirmation: "" };

/**
 * Changement de mot de passe : l'ancien est exigé, les autres sessions sont fermées
 * côté serveur et une alerte de sécurité est envoyée par e-mail.
 */
export function PasswordChangeForm() {
  const [form, setForm] = useState(empty);
  const [error, setError] = useState<ApiError | null>(null);
  const [done, setDone] = useState(false);
  const [pending, setPending] = useState(false);

  const set = (name: keyof typeof empty) => (e: React.ChangeEvent<HTMLInputElement>) =>
    setForm((f) => ({ ...f, [name]: e.target.value }));

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setPending(true);
    setError(null);
    setDone(false);
    try {
      await api("/auth/password", { method: "PUT", body: form });
      setForm(empty);
      setDone(true);
    } catch (err) {
      setError(err instanceof ApiError ? err : new ApiError(0, "Modification impossible."));
    } finally {
      setPending(false);
    }
  }

  const general = error && Object.keys(error.errors).length === 0 ? error.message : null;

  return (
    <section aria-labelledby="mot-de-passe" className="flex flex-col gap-4 rounded-2xl border border-line p-6">
      <div>
        <h2 id="mot-de-passe" className="text-lg font-semibold">
          Mot de passe
        </h2>
        <p className="text-sm text-muted">
          Vos autres sessions seront déconnectées et vous recevrez un e-mail de confirmation.
        </p>
      </div>

      {done ? <Alert tone="success">Mot de passe modifié.</Alert> : null}
      {general ? <Alert tone="error">{general}</Alert> : null}

      <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
        <Field
          label="Mot de passe actuel"
          type="password"
          autoComplete="current-password"
          required
          value={form.current_password}
          onChange={set("current_password")}
          error={error?.field("current_password")}
        />
        <Field
          label="Nouveau mot de passe"
          type="password"
          autoComplete="new-password"
          required
          value={form.password}
          onChange={set("password")}
          error={error?.field("password")}
          hint="12 caractères minimum, avec majuscules, minuscules et chiffres."
        />
        <Field
          label="Confirmation"
          type="password"
          autoComplete="new-password"
          required
          value={form.password_confirmation}
          onChange={set("password_confirmation")}
        />
        <button type="submit" disabled={pending} className={`${buttonPrimary} self-start`}>
          {pending ? "Modification…" : "Modifier le mot de passe"}
        </button>
      </form>
    </section>
  );
}
