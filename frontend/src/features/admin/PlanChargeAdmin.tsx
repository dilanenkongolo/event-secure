"use client";

import { useCallback, useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonGhost, buttonPrimary, inputClass } from "@/components/ui/styles";
import { needsMfaSetup } from "@/features/auth/AuthProvider";
import { useSignedIn } from "@/features/checkout/useSignedIn";
import { ApiError, api } from "@/lib/api-client";
import { formatDateTime, formatMoney } from "@/lib/format";
import type { CursorPage, PlanCharge, PlanChargeStatus } from "@/types/api";

const statusLabel: Record<PlanChargeStatus, string> = { PENDING: "À payer", PAID: "Payé", CANCELLED: "Annulé" };

/**
 * Frais Premium et abonnements. Un paiement reçu hors ligne (espèces, virement) est validé ici
 * avec sa référence ; il active alors la formule (publication Premium, mois d'abonnement).
 */
export function PlanChargeAdmin() {
  const user = useSignedIn();
  const isAdmin = !!user && user.roles.includes("admin") && !needsMfaSetup(user);

  const [status, setStatus] = useState<PlanChargeStatus | "">("PENDING");
  const [charges, setCharges] = useState<PlanCharge[] | undefined>();
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(
    () =>
      api<CursorPage<PlanCharge>>(`/admin/plan-charges${status ? `?status=${status}` : ""}`)
        .then((r) => setCharges(r.data))
        .catch((e) => setError(e instanceof ApiError ? e.message : "Chargement impossible.")),
    [status],
  );

  useEffect(() => {
    if (isAdmin) load();
  }, [isAdmin, load]);

  if (!isAdmin) return null;

  return (
    <section aria-labelledby="frais" className="flex flex-col gap-5 rounded-2xl border border-line p-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 id="frais" className="text-lg font-semibold">
            Frais des formules
          </h2>
          <p className="text-sm text-muted">Frais Premium par événement et abonnements mensuels.</p>
        </div>
        <label className="flex items-center gap-2 text-sm">
          Statut
          <select value={status} onChange={(e) => setStatus(e.target.value as PlanChargeStatus | "")} className={`${inputClass} w-auto`}>
            <option value="PENDING">À payer</option>
            <option value="PAID">Payés</option>
            <option value="CANCELLED">Annulés</option>
            <option value="">Tous</option>
          </select>
        </label>
      </div>

      {error ? <Alert tone="error">{error}</Alert> : null}
      {charges === undefined ? (
        <div className="h-24 animate-pulse rounded-xl bg-soft" />
      ) : charges.length === 0 ? (
        <p className="text-sm text-muted">Aucun frais.</p>
      ) : (
        <ul className="divide-y divide-line">
          {charges.map((charge) => (
            <ChargeRow key={charge.uuid} charge={charge} onChanged={load} />
          ))}
        </ul>
      )}
    </section>
  );
}

function ChargeRow({ charge, onChanged }: { charge: PlanCharge; onChanged: () => void }) {
  const [reference, setReference] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function act(path: "mark-paid" | "cancel") {
    if (path === "cancel" && !window.confirm("Annuler ce frais ? Un brouillon Premium repasse en formule Standard.")) return;
    setBusy(true);
    setError(null);
    try {
      await api(`/admin/plan-charges/${charge.uuid}/${path}`, {
        method: "POST",
        body: path === "mark-paid" ? { reference: reference.trim() } : {},
      });
      onChanged();
    } catch (err) {
      setError(err instanceof ApiError ? (err.field("reference") ?? err.message) : "Action impossible.");
    } finally {
      setBusy(false);
    }
  }

  const what =
    charge.kind === "MONTHLY" ? "Abonnement (1 mois)" : `${charge.plan?.name ?? "Premium"} · ${charge.event?.title ?? "événement"}`;

  return (
    <li className="flex flex-col gap-3 py-4">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <p className="font-medium">
          {charge.organizer?.company_name} — {what}
        </p>
        <p className="font-semibold tabular-nums">{formatMoney(charge.amount, charge.currency)}</p>
      </div>
      <p className="text-sm text-muted">
        {statusLabel[charge.status]}
        {charge.created_at ? ` · demandé le ${formatDateTime(charge.created_at)}` : ""}
        {charge.paid_at ? ` · payé le ${formatDateTime(charge.paid_at)}` : ""}
        {charge.payment_reference ? ` · réf. ${charge.payment_reference}` : ""}
        {charge.marked_paid_by ? ` · validé par ${charge.marked_paid_by}` : ""}
        {charge.period_ends_at ? ` · jusqu’au ${formatDateTime(charge.period_ends_at)}` : ""}
      </p>
      {charge.status === "PENDING" ? (
        <div className="flex flex-wrap items-center gap-2">
          <input
            aria-label="Référence du paiement reçu"
            placeholder="Référence (reçu, virement…)"
            value={reference}
            onChange={(e) => setReference(e.target.value)}
            className={`${inputClass} max-w-64`}
          />
          <button type="button" disabled={busy || reference.trim().length < 3} onClick={() => act("mark-paid")} className={buttonPrimary}>
            Marquer payé
          </button>
          <button type="button" disabled={busy} onClick={() => act("cancel")} className={buttonGhost}>
            Annuler
          </button>
        </div>
      ) : null}
      {error ? <p className="text-sm text-danger">{error}</p> : null}
    </li>
  );
}
