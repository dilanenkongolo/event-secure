"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary } from "@/components/ui/styles";
import { needsMfaSetup } from "@/features/auth/AuthProvider";
import { useSignedIn } from "@/features/checkout/useSignedIn";
import { ApiError, api } from "@/lib/api-client";
import { formatDateTime } from "@/lib/format";
import type { ExchangeRate } from "@/types/api";

type Payload = { data: ExchangeRate[]; meta: { current: ExchangeRate | null; max_age_hours: number } };

const sourceLabel: Record<ExchangeRate["source"], string> = {
  manual: "Saisie",
  command: "Commande",
  seed: "Initial",
};

/**
 * Taux USD → CDF : CinetPay RDC n'encaisse qu'en francs congolais, les commandes en dollars
 * sont converties au paiement. Sans taux récent, ces paiements sont suspendus.
 */
export function ExchangeRateAdmin() {
  const user = useSignedIn();
  const isAdmin = !!user && user.roles.includes("admin") && !needsMfaSetup(user);

  const [payload, setPayload] = useState<Payload | undefined>();
  const [rate, setRate] = useState("");
  const [needsConfirm, setNeedsConfirm] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);
  const [saved, setSaved] = useState(false);
  const [busy, setBusy] = useState(false);

  const load = useCallback(
    () =>
      api<Payload>("/admin/exchange-rates")
        .then(setPayload)
        .catch((e) => setError(e instanceof ApiError ? e : new ApiError(0, "Chargement impossible."))),
    [],
  );

  useEffect(() => {
    if (isAdmin) load();
  }, [isAdmin, load]);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setSaved(false);
    try {
      await api("/admin/exchange-rates", { method: "POST", body: { rate: rate.trim(), confirm: needsConfirm } });
      setRate("");
      setNeedsConfirm(false);
      setSaved(true);
      await load();
    } catch (err) {
      const apiError = err instanceof ApiError ? err : new ApiError(0, "Enregistrement impossible.");
      setNeedsConfirm(!!apiError.field("confirm"));
      setError(apiError);
    } finally {
      setBusy(false);
    }
  }

  if (user && needsMfaSetup(user)) {
    return (
      <Alert tone="error">
        La double authentification est obligatoire pour l&apos;administration.{" "}
        <Link href="/compte/securite?obligatoire=1" className="font-medium underline">
          L&apos;activer maintenant
        </Link>
      </Alert>
    );
  }
  if (user && !user.roles.includes("admin")) return <Alert>Cet espace est réservé aux administrateurs.</Alert>;
  if (payload === undefined) {
    return error ? <Alert tone="error">{error.message}</Alert> : <div className="h-64 animate-pulse rounded-2xl bg-soft" />;
  }

  const current = payload.meta.current;

  return (
    <section aria-labelledby="taux" className="flex flex-col gap-5 rounded-2xl border border-line p-6">
      <div>
        <h2 id="taux" className="text-lg font-semibold">
          Taux de change USD → CDF
        </h2>
        <p className="text-sm text-muted">
          CinetPay RDC n’encaisse qu’en francs congolais : les commandes en dollars sont débitées en CDF à ce taux, figé au
          lancement de chaque paiement. Au-delà de {payload.meta.max_age_hours} h sans mise à jour, ces paiements sont
          suspendus.
        </p>
      </div>

      {current ? (
        <p className="text-2xl font-semibold">
          1 USD = {current.rate} CDF
          <span className="ml-2 text-sm font-normal text-muted">depuis le {formatDateTime(current.effective_at)}</span>
        </p>
      ) : (
        <Alert tone="error">
          Aucun taux valide : les commandes en dollars ne peuvent pas être payées. Saisissez le taux du jour.
        </Alert>
      )}

      {saved ? <Alert tone="success">Taux enregistré.</Alert> : null}
      {error && !error.field("rate") && !error.field("confirm") ? <Alert tone="error">{error.message}</Alert> : null}

      <form onSubmit={submit} className="flex flex-wrap items-end gap-3" noValidate>
        <div className="min-w-56 flex-1">
          <Field
            label="Nouveau taux (CDF pour 1 USD)"
            inputMode="decimal"
            required
            value={rate}
            onChange={(e) => {
              setRate(e.target.value);
              setNeedsConfirm(false);
            }}
            placeholder="2850"
            error={error?.field("rate") ?? error?.field("confirm")}
          />
        </div>
        <button type="submit" disabled={busy || rate.trim() === ""} className={buttonPrimary}>
          {needsConfirm ? "Confirmer ce taux" : "Enregistrer"}
        </button>
      </form>

      {payload.data.length > 0 ? (
        <table className="w-full text-sm">
          <caption className="sr-only">Historique des taux</caption>
          <thead className="text-left text-muted">
            <tr>
              <th className="py-2 font-medium">Date</th>
              <th className="py-2 font-medium">Taux</th>
              <th className="py-2 font-medium">Origine</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-line">
            {payload.data.map((r) => (
              <tr key={r.uuid}>
                <td className="py-2">{formatDateTime(r.effective_at)}</td>
                <td className="py-2 tabular-nums">{r.rate} CDF</td>
                <td className="py-2 text-muted">
                  {sourceLabel[r.source]}
                  {r.author ? ` · ${r.author}` : ""}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      ) : null}
    </section>
  );
}
