"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useRef, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonPrimary, buttonSecondary } from "@/components/ui/styles";
import { orderStatusLabel, orderStatusTone, paymentStatusLabel, safePaymentUrl } from "@/features/checkout/status";
import { useSignedIn } from "@/features/checkout/useSignedIn";
import { ApiError, api } from "@/lib/api-client";
import { formatDateTime, formatMoney } from "@/lib/format";
import type { Order, Payment, PaymentConversion, PaymentMethod, Resource } from "@/types/api";

/** Vérification après retour de la page de paiement : toutes les 4 s pendant 2 minutes. */
const POLL_INTERVAL_MS = 4000;
const POLL_MAX = 30;

export function OrderDetail({ uuid }: { uuid: string }) {
  const user = useSignedIn();
  const searchParams = useSearchParams();
  const returning = searchParams.get("retour") === "1";

  const [order, setOrder] = useState<Order | null | undefined>();
  const [methods, setMethods] = useState<PaymentMethod[]>([]);
  const [conversion, setConversion] = useState<PaymentConversion | null>(null);
  const [method, setMethod] = useState<string>("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [now, setNow] = useState(() => Date.now());
  // Une clé par tentative : réutilisée si la même tentative est renvoyée (réseau coupé)
  const idempotencyKey = useRef<string | null>(null);

  const load = useCallback(
    () =>
      api<Resource<Order>>(`/orders/${uuid}`)
        .then(({ data }) => setOrder(data))
        .catch((e) => (e instanceof ApiError && e.status === 404 ? setOrder(null) : setError(e.message))),
    [uuid],
  );

  useEffect(() => {
    if (user) load();
  }, [user, load]);

  const currency = order?.currency;
  const total = order?.total_amount;
  const payable = order?.payable ?? false;
  const eventUuid = order?.event?.uuid;

  useEffect(() => {
    if (!currency || !total || !payable) return;
    let cancelled = false;
    // L'événement filtre les moyens selon sa formule (Découverte : Mobile Money uniquement)
    api<{ data: PaymentMethod[]; meta: { conversion: PaymentConversion | null } }>(
      `/payment-methods?currency=${currency}&amount=${total}${eventUuid ? `&event=${eventUuid}` : ""}`,
    )
      .then(({ data, meta }) => {
        if (cancelled) return;
        setMethods(data);
        setConversion(meta.conversion);
      })
      .catch(() => !cancelled && setMethods([]));
    return () => {
      cancelled = true;
    };
  }, [currency, total, payable, eventUuid]);

  useEffect(() => {
    if (!payable) return;
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, [payable]);

  const latest: Payment | undefined = order?.payments?.[0];
  const awaiting = latest !== undefined && (latest.status === "PENDING" || latest.status === "INITIATED");
  const latestUuid = awaiting ? latest.uuid : null;

  // Retour de la page de paiement : seule l'API, après vérification auprès de l'agrégateur, fait foi
  useEffect(() => {
    if (!returning || !latestUuid) return;
    let tries = 0;
    let stopped = false;
    const timer = setInterval(async () => {
      tries++;
      try {
        const { data } = await api<Resource<Payment>>(`/payments/${latestUuid}`);
        if (data.status !== "PENDING" && data.status !== "INITIATED") {
          stopped = true;
          clearInterval(timer);
          await load();
        }
      } catch {
        // Erreur passagère : nouvel essai au prochain tour
      }
      if (tries >= POLL_MAX && !stopped) clearInterval(timer);
    }, POLL_INTERVAL_MS);
    return () => clearInterval(timer);
  }, [returning, latestUuid, load]);

  async function pay() {
    if (!method) return;
    setError(null);
    setBusy(true);
    idempotencyKey.current ??= crypto.randomUUID();
    try {
      const { data } = await api<Resource<Payment>>(`/orders/${uuid}/payments`, {
        method: "POST",
        body: { method },
        headers: { "Idempotency-Key": idempotencyKey.current },
      });
      idempotencyKey.current = null;
      const target = safePaymentUrl(data.payment_url);
      if (!target) throw new Error("Adresse de paiement refusée.");
      window.location.assign(target);
    } catch (e) {
      if (e instanceof ApiError) idempotencyKey.current = null;
      setError(e instanceof Error ? e.message : "Le paiement n’a pas pu démarrer.");
      setBusy(false);
      if (e instanceof ApiError && e.status === 409) load();
    }
  }

  async function cancel() {
    if (!window.confirm("Annuler cette commande et libérer les places ?")) return;
    setBusy(true);
    try {
      const { data } = await api<Resource<Order>>(`/orders/${uuid}/cancel`, { method: "POST" });
      setOrder(data);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Annulation impossible.");
    } finally {
      setBusy(false);
    }
  }

  if (order === null) return <Alert tone="error">Commande introuvable.</Alert>;
  if (order === undefined) {
    return error ? <Alert tone="error">{error}</Alert> : <div className="h-96 animate-pulse rounded-2xl bg-soft" />;
  }

  const remaining = Math.max(0, new Date(order.expires_at).getTime() - now);
  const charged = methods.find((m) => m.code === method)?.charge_currency;
  const converted = conversion !== null && conversion.amount !== null && (charged ?? conversion.to) === conversion.to;
  const payLabel = converted
    ? `Payer ${formatMoney(conversion.amount!, conversion.to)}`
    : `Payer ${formatMoney(order.total_amount, order.currency)}`;
  const minutes = Math.floor(remaining / 60000);
  const seconds = Math.floor((remaining % 60000) / 1000);

  return (
    <div className="flex flex-col gap-6">
      <header className="flex flex-wrap items-start gap-3">
        <div className="flex flex-col gap-1">
          <p className="text-sm text-muted">Commande {order.reference}</p>
          <h1 className="text-2xl font-semibold tracking-tight">{order.event?.title}</h1>
          {order.event ? (
            <p className="text-sm text-muted first-letter:uppercase">
              {formatDateTime(order.event.starts_at)}
              {order.event.venue ? ` · ${order.event.venue.name}, ${order.event.venue.city}` : ""}
            </p>
          ) : null}
        </div>
        <span className={`ml-auto rounded-full px-3 py-1 text-sm font-medium ${orderStatusTone[order.status]}`}>
          {orderStatusLabel[order.status]}
        </span>
      </header>

      {awaiting ? (
        <Alert>
          {returning
            ? "Vérification du paiement en cours auprès de l’opérateur… Cette page se met à jour automatiquement."
            : "Un paiement est en attente de confirmation par l’opérateur."}
        </Alert>
      ) : null}
      {order.status === "PAID" ? (
        <Alert tone="success">
          Paiement confirmé. Vos billets nominatifs sont envoyés par e-mail et disponibles dans{" "}
          <Link href="/billets" className="font-medium underline">
            Mes billets
          </Link>
          .
        </Alert>
      ) : null}
      {latest?.status === "FAILED" && order.payable ? (
        <Alert tone="error">Le dernier paiement a échoué. Vous pouvez réessayer, avec le même moyen ou un autre.</Alert>
      ) : null}
      {latest?.status === "DISPUTED" ? (
        <Alert tone="error">
          Votre paiement est en cours de vérification par nos équipes : le montant reçu ne correspond pas ou les places ne
          sont plus disponibles. Vous serez remboursé si nécessaire.
        </Alert>
      ) : null}
      {error ? <Alert tone="error">{error}</Alert> : null}

      <section aria-labelledby="billets" className="flex flex-col gap-2">
        <h2 id="billets" className="text-lg font-semibold">
          Billets
        </h2>
        <ul className="divide-y divide-line rounded-2xl border border-line">
          {order.items?.map((item, i) => (
            <li key={i} className="flex items-center gap-3 p-4">
              <div className="flex flex-col">
                <span className="font-medium">{item.attendee_name}</span>
                <span className="text-xs text-muted">{item.ticket_type.name}</span>
              </div>
              <span className="ml-auto">{formatMoney(item.unit_price, order.currency)}</span>
            </li>
          ))}
          <li className="flex items-center gap-3 p-4 font-semibold">
            Total
            <span className="ml-auto text-lg">{formatMoney(order.total_amount, order.currency)}</span>
          </li>
        </ul>
      </section>

      {order.payable ? (
        <section aria-labelledby="paiement" className="flex flex-col gap-3">
          <div className="flex flex-wrap items-baseline gap-2">
            <h2 id="paiement" className="text-lg font-semibold">
              Paiement
            </h2>
            <p className="text-sm text-muted" aria-live="off">
              Places réservées encore {minutes} min {String(seconds).padStart(2, "0")} s
            </p>
          </div>
          {converted ? (
            <Alert>
              L’opérateur encaisse en francs congolais : vous serez débité d’environ{" "}
              <strong>{formatMoney(conversion.amount!, conversion.to)}</strong> pour{" "}
              {formatMoney(order.total_amount, order.currency)} (1 {conversion.from} = {conversion.rate} {conversion.to}
              {conversion.effective_at ? `, taux du ${formatDateTime(conversion.effective_at)}` : ""}). Le montant exact est
              figé au lancement du paiement et affiché sur la page de l’opérateur.
            </Alert>
          ) : null}
          {methods.length === 0 && conversion === null && order.currency === "USD" ? (
            <Alert tone="error">
              Le paiement des commandes en dollars est momentanément indisponible (taux de change en cours de mise à
              jour). Réessayez plus tard.
            </Alert>
          ) : null}
          <fieldset className="grid gap-2 sm:grid-cols-2" disabled={busy}>
            <legend className="sr-only">Moyen de paiement</legend>
            {methods.map((m) => (
              <label
                key={m.code}
                className={`flex cursor-pointer items-center gap-3 rounded-xl border p-3 ${
                  method === m.code ? "border-brand bg-lime/40" : "border-line hover:bg-soft"
                }`}
              >
                <input
                  type="radio"
                  name="method"
                  value={m.code}
                  checked={method === m.code}
                  onChange={() => {
                    setMethod(m.code);
                    idempotencyKey.current = null;
                  }}
                />
                <span className="font-medium">{m.name}</span>
                <span className="ml-auto text-xs text-muted">{m.channel === "CREDIT_CARD" ? "Carte" : "Mobile money"}</span>
              </label>
            ))}
          </fieldset>
          <div className="flex flex-wrap gap-3">
            <button type="button" className={buttonPrimary} onClick={pay} disabled={!method || busy || remaining === 0}>
              {busy ? "Redirection…" : payLabel}
            </button>
            <button type="button" className={buttonSecondary} onClick={cancel} disabled={busy}>
              Annuler la commande
            </button>
          </div>
          <p className="text-xs text-muted">
            Vous serez redirigé vers la page sécurisée de l’opérateur. EVENT SECURE ne voit ni ne stocke vos
            informations de carte ou votre code mobile money.
          </p>
        </section>
      ) : null}

      {order.payments && order.payments.length > 0 ? (
        <section aria-labelledby="tentatives" className="flex flex-col gap-2">
          <h2 id="tentatives" className="text-sm font-semibold text-muted">
            Tentatives de paiement
          </h2>
          <ul className="text-sm text-muted">
            {order.payments.map((p) => (
              <li key={p.uuid}>
                {formatDateTime(p.created_at)} · {p.method.replace("_", " ")} · {formatMoney(p.amount, p.currency)}
                {p.exchange_rate ? ` (1 ${p.order_currency} = ${p.exchange_rate} ${p.currency})` : ""} ·{" "}
                {paymentStatusLabel[p.status]}
                {p.payer_phone ? ` · ${p.payer_phone}` : ""}
              </li>
            ))}
          </ul>
        </section>
      ) : null}

      <Link href="/commandes" className="text-sm text-muted hover:text-foreground">
        ← Toutes mes commandes
      </Link>
    </div>
  );
}
