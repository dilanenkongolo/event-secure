"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useEffect, useId, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { CodeInput } from "@/components/ui/CodeInput";
import { Field } from "@/components/ui/Field";
import { buttonPrimary, buttonSecondary } from "@/components/ui/styles";
import { homeFor, useAuth } from "@/features/auth/AuthProvider";
import { RecoveryCodes } from "@/features/auth/RecoveryCodes";
import { api, ApiError } from "@/lib/api-client";
import { formatDateTime } from "@/lib/format";
import type { MfaSetup, MfaStatus } from "@/types/api";

type Step =
  | { name: "overview" }
  | { name: "password" }
  | { name: "scan"; setup: MfaSetup }
  | { name: "codes"; codes: string[]; afterSetup: boolean }
  | { name: "regenerate" }
  | { name: "disable" };

async function fetchStatus(): Promise<MfaStatus | null> {
  try {
    return (await api<{ data: MfaStatus }>("/auth/mfa")).data;
  } catch {
    return null;
  }
}

/** Secret affiché par groupes de 4 pour la saisie manuelle dans l'application. */
function groupSecret(secret: string): string {
  return secret.match(/.{1,4}/g)?.join(" ") ?? secret;
}

export function SecuritySettings() {
  const { user, refresh } = useAuth();
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const codeId = useId();

  const [status, setStatus] = useState<MfaStatus | null>(null);
  const [step, setStep] = useState<Step>({ name: "overview" });
  const [code, setCode] = useState("");
  const [error, setError] = useState<ApiError | null>(null);
  const [pending, setPending] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    if (user === null) router.replace(`/connexion?next=${encodeURIComponent(pathname)}`);
  }, [user, router, pathname]);

  useEffect(() => {
    if (!user) return;
    let cancelled = false;
    fetchStatus().then((s) => {
      if (!cancelled) setStatus(s);
    });
    return () => {
      cancelled = true;
    };
  }, [user]);

  function go(next: Step) {
    setStep(next);
    setCode("");
    setError(null);
  }

  async function run<T>(action: () => Promise<T>): Promise<T | undefined> {
    setPending(true);
    setError(null);
    try {
      return await action();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError(0, "Réseau indisponible."));
      setCode("");
      return undefined;
    } finally {
      setPending(false);
    }
  }

  async function startSetup(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const password = new FormData(event.currentTarget).get("password");
    const result = await run(() => api<{ data: MfaSetup }>("/auth/mfa/setup", { method: "POST", body: { password } }));
    if (result) go({ name: "scan", setup: result.data });
  }

  async function confirmSetup(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const result = await run(() => api<{ data: { recovery_codes: string[] } }>("/auth/mfa/confirm", { method: "POST", body: { code } }));
    if (result) go({ name: "codes", codes: result.data.recovery_codes, afterSetup: true });
  }

  async function regenerate(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const result = await run(() =>
      api<{ data: { recovery_codes: string[] } }>("/auth/mfa/recovery-codes", { method: "POST", body: { code } }),
    );
    if (result) go({ name: "codes", codes: result.data.recovery_codes, afterSetup: false });
  }

  async function disable(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const password = new FormData(event.currentTarget).get("password");
    const done = await run(async () => {
      await api("/auth/mfa", { method: "DELETE", body: { password, code } });
      return true;
    });
    if (done) {
      await refresh();
      setStatus(await fetchStatus());
      setNotice("Double authentification désactivée.");
      go({ name: "overview" });
    }
  }

  async function finish(afterSetup: boolean) {
    await refresh();
    setStatus(await fetchStatus());
    go({ name: "overview" });
    setNotice(afterSetup ? "Double authentification activée." : "Nouveaux codes de récupération enregistrés ; les anciens ne fonctionnent plus.");
    // Activation imposée par le rôle : on reprend le parcours vers l'espace de l'utilisateur
    if (afterSetup && user?.mfa_required) router.push(homeFor({ ...user, mfa_enabled: true }));
  }

  if (!user || !status) {
    return <div className="h-64 animate-pulse rounded-2xl bg-soft" aria-busy="true" />;
  }

  const fieldError = (name: string) => error?.field(name);
  const generalError = error && Object.keys(error.errors).length === 0 ? error.message : error?.field("mfa");
  const remainingParam = searchParams.get("codes_restants");

  return (
    <section className="flex flex-col gap-5 rounded-2xl border border-line p-6">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-xl font-semibold">Double authentification (TOTP)</h2>
          <p className="text-sm text-muted">
            Un code à 6 chiffres, généré par une application sur votre téléphone, est demandé après le mot de passe.
          </p>
        </div>
        <span
          className={`rounded-full border px-3 py-1 text-xs font-semibold ${
            status.enabled ? "border-brand/30 bg-lime" : "border-danger/30 bg-danger/10 text-danger"
          }`}
        >
          {status.enabled ? "Activée" : "Désactivée"}
        </span>
      </header>

      {notice ? <Alert tone="success">{notice}</Alert> : null}
      {generalError ? <Alert tone="error">{generalError}</Alert> : null}

      {step.name === "overview" ? (
        status.enabled ? (
          <div className="flex flex-col gap-4">
            {remainingParam ? (
              <Alert tone="info">Il vous reste {remainingParam} code(s) de récupération. Générez-en de nouveaux.</Alert>
            ) : null}
            <dl className="grid gap-2 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-muted">Activée le</dt>
                <dd className="first-letter:uppercase">{status.confirmed_at ? formatDateTime(status.confirmed_at) : "—"}</dd>
              </div>
              <div>
                <dt className="text-muted">Codes de récupération restants</dt>
                <dd className={status.recovery_codes_remaining <= 2 ? "font-semibold text-danger" : ""}>
                  {status.recovery_codes_remaining} sur 8
                </dd>
              </div>
            </dl>
            <div className="flex flex-wrap gap-2">
              <button type="button" className={buttonSecondary} onClick={() => go({ name: "regenerate" })}>
                Générer de nouveaux codes de récupération
              </button>
              {!status.required ? (
                <button type="button" className={`${buttonSecondary} text-danger`} onClick={() => go({ name: "disable" })}>
                  Désactiver
                </button>
              ) : null}
            </div>
            {status.required ? (
              <p className="text-xs text-muted">Obligatoire pour votre rôle : elle ne peut pas être désactivée.</p>
            ) : null}
          </div>
        ) : (
          <div className="flex flex-col gap-4">
            {status.required ? (
              <Alert tone="error">
                Votre rôle donne accès à des données sensibles : la double authentification est <strong>obligatoire</strong>{" "}
                avant d&apos;accéder à votre espace.
              </Alert>
            ) : null}
            <ol className="list-decimal space-y-1 pl-5 text-sm text-muted">
              <li>Installez une application d&apos;authentification (Google Authenticator, Microsoft Authenticator, Aegis…).</li>
              <li>Scannez le QR Code affiché à l&apos;étape suivante.</li>
              <li>Saisissez le code à 6 chiffres pour confirmer.</li>
            </ol>
            <button type="button" className={`${buttonPrimary} self-start`} onClick={() => go({ name: "password" })}>
              Activer la double authentification
            </button>
          </div>
        )
      ) : null}

      {step.name === "password" ? (
        <form onSubmit={startSetup} className="flex max-w-sm flex-col gap-4" noValidate>
          <Field
            label="Confirmez votre mot de passe"
            name="password"
            type="password"
            autoComplete="current-password"
            required
            autoFocus
            error={fieldError("password")}
          />
          <div className="flex gap-2">
            <button type="submit" className={buttonPrimary} disabled={pending}>
              {pending ? "Vérification…" : "Continuer"}
            </button>
            <button type="button" className={buttonSecondary} onClick={() => go({ name: "overview" })}>
              Annuler
            </button>
          </div>
        </form>
      ) : null}

      {step.name === "scan" ? (
        <form onSubmit={confirmSetup} className="grid gap-6 sm:grid-cols-[auto_1fr]" noValidate>
          <div className="flex flex-col items-center gap-2">
            {/* data URI SVG généré par l'API : affiché comme image, jamais interprété comme du HTML */}
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={step.setup.qr_svg} alt="QR Code à scanner avec votre application d'authentification" width={220} height={220} className="rounded-lg bg-white p-2" />
          </div>
          <div className="flex flex-col gap-4">
            <div className="text-sm">
              <p className="mb-1 font-medium">Impossible de scanner ? Saisissez cette clé :</p>
              <code className="block rounded-lg bg-soft px-3 py-2 font-mono text-sm break-all select-all">
                {groupSecret(step.setup.secret)}
              </code>
            </div>
            <div className="flex flex-col gap-1.5">
              <label htmlFor={codeId} className="text-sm font-medium">
                Code affiché par l&apos;application
              </label>
              <CodeInput id={codeId} value={code} onChange={setCode} invalid={!!fieldError("code")} autoFocus />
              {fieldError("code") ? <p className="text-sm text-danger">{fieldError("code")}</p> : null}
            </div>
            <div className="flex gap-2">
              <button type="submit" className={buttonPrimary} disabled={pending || code.length !== 6}>
                {pending ? "Vérification…" : "Confirmer l'activation"}
              </button>
              <button type="button" className={buttonSecondary} onClick={() => go({ name: "overview" })}>
                Annuler
              </button>
            </div>
          </div>
        </form>
      ) : null}

      {step.name === "codes" ? <RecoveryCodes codes={step.codes} onDone={() => finish(step.afterSetup)} /> : null}

      {step.name === "regenerate" || step.name === "disable" ? (
        <form onSubmit={step.name === "regenerate" ? regenerate : disable} className="flex max-w-sm flex-col gap-4" noValidate>
          {step.name === "regenerate" ? (
            <p className="text-sm text-muted">Les codes de récupération actuels cesseront de fonctionner.</p>
          ) : (
            <>
              <p className="text-sm text-muted">Votre compte ne sera plus protégé que par le mot de passe.</p>
              <Field label="Mot de passe" name="password" type="password" autoComplete="current-password" required error={fieldError("password")} />
            </>
          )}
          <div className="flex flex-col gap-1.5">
            <label htmlFor={codeId} className="text-sm font-medium">
              Code actuel de l&apos;application
            </label>
            <CodeInput id={codeId} value={code} onChange={setCode} invalid={!!fieldError("code")} />
            {fieldError("code") ? <p className="text-sm text-danger">{fieldError("code")}</p> : null}
          </div>
          <div className="flex gap-2">
            <button type="submit" className={buttonPrimary} disabled={pending || code.length !== 6}>
              {pending ? "Vérification…" : step.name === "regenerate" ? "Générer" : "Désactiver"}
            </button>
            <button type="button" className={buttonSecondary} onClick={() => go({ name: "overview" })}>
              Annuler
            </button>
          </div>
        </form>
      ) : null}
    </section>
  );
}
