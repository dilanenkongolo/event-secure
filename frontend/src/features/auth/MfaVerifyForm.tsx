"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useId, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { CodeInput } from "@/components/ui/CodeInput";
import { Field } from "@/components/ui/Field";
import { buttonPrimary } from "@/components/ui/styles";
import { homeFor, useAuth } from "@/features/auth/AuthProvider";
import { api, ApiError } from "@/lib/api-client";
import { safeInternalPath } from "@/lib/format";
import type { Resource, User } from "@/types/api";

type VerifyResponse = Resource<User> & { meta?: { recovery_codes_remaining?: number } };

export function MfaVerifyForm() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const { setUser } = useAuth();
  const codeId = useId();

  const [useRecovery, setUseRecovery] = useState(false);
  const [code, setCode] = useState("");
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);

  // Connexion en attente expirée ou annulée : retour au mot de passe
  const expired = error?.code === "mfa_challenge_expired";

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setPending(true);
    setError(null);

    try {
      const response = await api<VerifyResponse>("/auth/mfa/verify", {
        method: "POST",
        body: useRecovery ? { recovery_code: form.get("recovery_code") } : { code },
      });
      setUser(response.data);

      const remaining = response.meta?.recovery_codes_remaining;
      if (useRecovery && remaining !== undefined && remaining <= 2) {
        // Peu de codes de secours : on envoie vers la page sécurité pour en générer
        router.push(`/compte/securite?codes_restants=${remaining}`);
      } else {
        router.push(safeInternalPath(searchParams.get("next"), homeFor(response.data)));
      }
      router.refresh();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError(0, "Vérification impossible : vérifiez votre réseau."));
      setCode("");
      setPending(false);
    }
  }

  if (expired) {
    return (
      <div className="flex flex-col gap-4">
        <Alert tone="error">{error.message}</Alert>
        <Link href="/connexion" className={buttonPrimary}>
          Revenir à la connexion
        </Link>
      </div>
    );
  }

  const message = error?.field(useRecovery ? "recovery_code" : "code") ?? error?.message;

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4" noValidate>
      {message ? <Alert tone="error">{message}</Alert> : null}

      {useRecovery ? (
        <Field
          label="Code de récupération"
          name="recovery_code"
          autoComplete="off"
          spellCheck={false}
          placeholder="XXXX-XXXX-XXXX"
          required
          autoFocus
          hint="Chaque code de récupération ne fonctionne qu'une seule fois."
        />
      ) : (
        <div className="flex flex-col gap-1.5">
          <label htmlFor={codeId} className="text-sm font-medium">
            Code à 6 chiffres
          </label>
          <CodeInput id={codeId} value={code} onChange={setCode} invalid={!!error} autoFocus />
          <p className="text-xs text-muted">Ouvrez votre application d&apos;authentification (Google Authenticator, Aegis…).</p>
        </div>
      )}

      <button type="submit" className={buttonPrimary} disabled={pending || (!useRecovery && code.length !== 6)}>
        {pending ? "Vérification…" : "Valider"}
      </button>

      <button
        type="button"
        onClick={() => {
          setUseRecovery((v) => !v);
          setError(null);
        }}
        className="text-sm font-medium text-brand hover:underline"
      >
        {useRecovery ? "Utiliser le code de l'application" : "Téléphone indisponible ? Utiliser un code de récupération"}
      </button>
    </form>
  );
}
