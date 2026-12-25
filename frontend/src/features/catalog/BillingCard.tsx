"use client";

import { useCallback, useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonPrimary } from "@/components/ui/styles";
import { formatFee } from "@/features/home/plans";
import { ApiError, api } from "@/lib/api-client";
import { formatDateTime, formatMoney } from "@/lib/format";
import type { Billing, Plan, PlanCharge } from "@/types/api";

/**
 * « Ma formule » : abonnement en cours, souscription ou renouvellement, et frais à régler
 * (Premium par événement, mois d'abonnement).
 */
export function BillingCard() {
  const [billing, setBilling] = useState<Billing | undefined>();
  const [subscription, setSubscription] = useState<Plan | undefined>();
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(
    () =>
      api<{ data: Billing }>("/organizer/billing")
        .then((r) => setBilling(r.data))
        .catch((e) => setError(e instanceof ApiError ? e.message : "Chargement impossible.")),
    [],
  );

  useEffect(() => {
    load();
    api<{ data: Plan[] }>("/plans")
      .then((r) => setSubscription(r.data.find((p) => p.code === "SUBSCRIPTION")))
      .catch(() => undefined);
  }, [load]);

  async function subscribe() {
    setBusy(true);
    setError(null);
    try {
      await api("/organizer/billing/subscription", { method: "POST" });
      await load();
    } catch (err) {
      setError(err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : "Demande impossible.");
    } finally {
      setBusy(false);
    }
  }

  if (billing === undefined) {
    return error ? <Alert tone="error">{error}</Alert> : <div className="mt-8 h-32 animate-pulse rounded-2xl bg-soft" />;
  }

  const pending = billing.charges.filter((c) => c.status === "PENDING");
  const pendingMonth = pending.some((c) => c.kind === "MONTHLY");
  const active = billing.subscription;

  return (
    <section aria-labelledby="ma-formule" className="mt-8 flex flex-col gap-4 rounded-2xl border border-line p-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h2 id="ma-formule" className="text-lg font-semibold">
            Ma formule
          </h2>
          {active ? (
            <p className="text-sm text-muted">
              Abonnement actif jusqu’au {active.active_until ? formatDateTime(active.active_until) : "—"} : événements illimités, à la
              une pendant toute la vente.
            </p>
          ) : (
            <p className="text-sm text-muted">
              Sans abonnement, choisissez la formule de chaque événement à sa création (Découverte, Standard ou Premium).
            </p>
          )}
        </div>
        {subscription && !pendingMonth ? (
          <button type="button" onClick={subscribe} disabled={busy} className={buttonPrimary}>
            {active ? "Payer le mois suivant" : "Souscrire à l’abonnement"} · {formatFee(subscription)} / mois
          </button>
        ) : null}
      </div>

      {error ? <Alert tone="error">{error}</Alert> : null}

      {pending.length > 0 ? (
        <div className="flex flex-col gap-2">
          <h3 className="text-sm font-semibold">À régler</h3>
          <ul className="divide-y divide-line rounded-xl border border-line">
            {pending.map((charge) => (
              <li key={charge.uuid} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                <span>{chargeLabel(charge)}</span>
                <span className="font-semibold tabular-nums">{formatMoney(charge.amount, charge.currency)}</span>
              </li>
            ))}
          </ul>
          <p className="text-xs text-muted">
            Réglez auprès de l’équipe EVENT SECURE (espèces, virement ou Mobile Money) : la formule est activée dès la validation du
            paiement.
          </p>
        </div>
      ) : null}
    </section>
  );
}

function chargeLabel(charge: PlanCharge): string {
  if (charge.kind === "MONTHLY") return "Abonnement : un mois";
  return `${charge.plan?.name ?? "Premium"} : ${charge.event?.title ?? "événement"}`;
}
