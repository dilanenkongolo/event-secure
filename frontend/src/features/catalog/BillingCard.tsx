"use client";

import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useRef, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonGhost, buttonPrimary, buttonSecondary } from "@/components/ui/styles";
import { formatFee } from "@/features/home/plans";
import { ApiError, api } from "@/lib/api-client";
import { formatDateTime, formatMoney } from "@/lib/format";
import type { Billing, Currency, PaymentConversion, PaymentMethod, PaymentStatus, Plan, PlanCharge } from "@/types/api";

type ChargePayment = {
  uuid: string;
  status: PaymentStatus;
  payment_url: string | null;
  amount: number;
  currency: Currency;
  charge: { uuid: string; kind: PlanCharge["kind"]; status: PlanCharge["status"] };
};

/**
 * « Ma formule » : abonnement en cours, souscription ou renouvellement, et frais à régler
 * (Premium par événement, mois d'abonnement), payables en ligne par CinetPay.
 */
export function BillingCard() {
  const returned = useSearchParams().get("paiement_frais");
  const [billing, setBilling] = useState<Billing | undefined>();
  const [subscription, setSubscription] = useState<Plan | undefined>();
  const [result, setResult] = useState<ChargePayment | null>(null);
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

  // Retour de la page de paiement : l'API revérifie la transaction auprès de l'agrégateur
  useEffect(() => {
    if (!returned || !/^[0-9a-f-]{36}$/i.test(returned)) return;
    api<{ data: ChargePayment }>(`/organizer/billing/payments/${returned}`)
      .then((r) => {
        setResult(r.data);
        load();
      })
      .catch(() => undefined);
  }, [returned, load]);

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

      {result ? <PaymentResult payment={result} /> : null}
      {error ? <Alert tone="error">{error}</Alert> : null}

      {pending.length > 0 ? (
        <div className="flex flex-col gap-2">
          <h3 className="text-sm font-semibold">À régler</h3>
          <ul className="divide-y divide-line rounded-xl border border-line">
            {pending.map((charge) => (
              <ChargeRow key={charge.uuid} charge={charge} />
            ))}
          </ul>
          <p className="text-xs text-muted">
            Paiement en ligne par Mobile Money ou carte (CinetPay, débité en francs congolais), ou auprès de l’équipe EVENT SECURE
            (espèces, virement) : la formule est activée dès la confirmation du paiement.
          </p>
        </div>
      ) : null}
    </section>
  );
}

function PaymentResult({ payment }: { payment: ChargePayment }) {
  if (payment.status === "SUCCEEDED") {
    return (
      <Alert tone="success">
        Paiement de {formatMoney(payment.amount, payment.currency)} confirmé :{" "}
        {payment.charge.kind === "MONTHLY" ? "votre mois d’abonnement est actif." : "votre événement Premium peut être publié."}
      </Alert>
    );
  }
  if (payment.status === "PENDING" || payment.status === "INITIATED") {
    return <Alert>Paiement en cours de confirmation par l’opérateur. Rechargez la page dans quelques instants.</Alert>;
  }
  if (payment.status === "DISPUTED") {
    return <Alert tone="error">Paiement reçu mais non appliqué (montant différent ou frais déjà réglé) : l’équipe vous contactera.</Alert>;
  }
  return <Alert tone="error">Le paiement n’a pas abouti. Vous pouvez réessayer.</Alert>;
}

function ChargeRow({ charge }: { charge: PlanCharge }) {
  const [open, setOpen] = useState(false);
  const [methods, setMethods] = useState<PaymentMethod[] | undefined>();
  const [conversion, setConversion] = useState<PaymentConversion | null>(null);
  const [method, setMethod] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const idempotencyKey = useRef<string | null>(null);

  useEffect(() => {
    if (!open || methods !== undefined) return;
    api<{ data: PaymentMethod[]; meta: { conversion: PaymentConversion | null } }>(
      `/payment-methods?currency=${charge.currency}&amount=${charge.amount}`,
    )
      .then(({ data, meta }) => {
        setMethods(data);
        setConversion(meta.conversion);
        setMethod(data[0]?.code ?? "");
      })
      .catch(() => setMethods([]));
  }, [open, methods, charge.currency, charge.amount]);

  async function pay() {
    setBusy(true);
    setError(null);
    // Même clé tant que l'organisateur ne change pas de moyen : un double clic ne crée pas deux transactions
    idempotencyKey.current ??= crypto.randomUUID();
    try {
      const { data } = await api<{ data: ChargePayment }>(`/organizer/billing/charges/${charge.uuid}/payments`, {
        method: "POST",
        body: { method },
        headers: { "Idempotency-Key": idempotencyKey.current },
      });
      if (data.payment_url) {
        window.location.assign(data.payment_url);
        return;
      }
      setError("Paiement déjà traité : rechargez la page.");
    } catch (err) {
      setError(err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : "Paiement impossible.");
      idempotencyKey.current = null;
    }
    setBusy(false);
  }

  const label = charge.kind === "MONTHLY" ? "Abonnement : un mois" : `${charge.plan?.name ?? "Premium"} : ${charge.event?.title ?? "événement"}`;

  return (
    <li className="flex flex-col gap-3 p-3 text-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span>{label}</span>
        <span className="flex items-center gap-3">
          <span className="font-semibold tabular-nums">{formatMoney(charge.amount, charge.currency)}</span>
          <button type="button" className={open ? buttonGhost : buttonSecondary} onClick={() => setOpen((o) => !o)} aria-expanded={open}>
            {open ? "Fermer" : "Payer en ligne"}
          </button>
        </span>
      </div>
      {open ? (
        methods === undefined ? (
          <div className="h-10 animate-pulse rounded-lg bg-soft" />
        ) : methods.length === 0 ? (
          <Alert tone="error">Paiement en ligne indisponible pour le moment (taux de change ou moyens de paiement).</Alert>
        ) : (
          <div className="flex flex-col gap-3">
            {conversion?.amount ? (
              <p className="text-muted">
                Débité en francs congolais : environ {formatMoney(conversion.amount, conversion.to)} (1 USD = {conversion.rate} CDF,
                montant exact figé au lancement du paiement).
              </p>
            ) : null}
            <div className="flex flex-wrap items-center gap-2">
              {methods.map((m) => (
                <label key={m.code} className={`flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 ${method === m.code ? "border-brand" : "border-line"}`}>
                  <input
                    type="radio"
                    name={`methode-${charge.uuid}`}
                    value={m.code}
                    checked={method === m.code}
                    onChange={() => {
                      setMethod(m.code);
                      idempotencyKey.current = null;
                    }}
                    className="accent-brand"
                  />
                  {m.name}
                </label>
              ))}
            </div>
            <div>
              <button type="button" onClick={pay} disabled={busy || method === ""} className={buttonPrimary}>
                {busy ? "Redirection…" : "Payer maintenant"}
              </button>
            </div>
            {error ? <p className="text-danger">{error}</p> : null}
          </div>
        )
      ) : null}
    </li>
  );
}
