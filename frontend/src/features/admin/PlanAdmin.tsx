"use client";

import { useCallback, useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary, buttonSecondary } from "@/components/ui/styles";
import { needsMfaSetup } from "@/features/auth/AuthProvider";
import { useSignedIn } from "@/features/checkout/useSignedIn";
import { planPrice, planUnit } from "@/features/home/plans";
import { ApiError, api } from "@/lib/api-client";
import { toMinorUnits } from "@/lib/format";
import type { Plan } from "@/types/api";

/**
 * Formules organisateur : montants, commission, mise à la une, limites et avantages affichés.
 * Un changement ne s'applique qu'aux événements publiés et frais créés ensuite.
 */
export function PlanAdmin() {
  const user = useSignedIn();
  const isAdmin = !!user && user.roles.includes("admin") && !needsMfaSetup(user);

  const [plans, setPlans] = useState<Plan[] | undefined>();
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(
    () =>
      api<{ data: Plan[] }>("/admin/plans")
        .then((r) => setPlans(r.data))
        .catch((e) => setError(e instanceof ApiError ? e.message : "Chargement impossible.")),
    [],
  );

  useEffect(() => {
    if (isAdmin) load();
  }, [isAdmin, load]);

  if (!isAdmin) return null;
  if (plans === undefined) {
    return error ? <Alert tone="error">{error}</Alert> : <div className="h-64 animate-pulse rounded-2xl bg-soft" />;
  }

  return (
    <section aria-labelledby="formules" className="flex flex-col gap-5 rounded-2xl border border-line p-6">
      <div>
        <h2 id="formules" className="text-lg font-semibold">
          Formules organisateur
        </h2>
        <p className="text-sm text-muted">
          Affichées sur l’accueil. Les événements déjà publiés gardent leur commission, les frais déjà demandés leur montant.
        </p>
      </div>
      <div className="flex flex-col gap-4">
        {plans.map((plan) => (
          <PlanEditor key={`${plan.code}-${plan.updated_at}`} plan={plan} onSaved={load} />
        ))}
      </div>
    </section>
  );
}

function PlanEditor({ plan, onSaved }: { plan: Plan; onSaved: () => void }) {
  const [open, setOpen] = useState(false);
  const [name, setName] = useState(plan.name);
  const [commission, setCommission] = useState(String(plan.commission_bps / 100).replace(".", ","));
  const [fee, setFee] = useState(String(plan.fee_amount / 100).replace(".", ","));
  const [days, setDays] = useState(String(plan.featured_days ?? ""));
  const [maxEvents, setMaxEvents] = useState(plan.max_events === null ? "" : String(plan.max_events));
  const [maxTickets, setMaxTickets] = useState(plan.max_tickets_per_event === null ? "" : String(plan.max_tickets_per_event));
  const [mobileOnly, setMobileOnly] = useState(plan.mobile_money_only);
  const [features, setFeatures] = useState(plan.features.join("\n"));
  const [active, setActive] = useState(plan.is_active);
  const [error, setError] = useState<ApiError | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const bps = toMinorUnits(commission);
    const feeMinor = toMinorUnits(fee);
    if (bps === null || (plan.billing !== "NONE" && feeMinor === null)) {
      setError(new ApiError(422, "Montant ou pourcentage invalide.", {}));
      return;
    }

    const body: Record<string, unknown> = {
      name: name.trim(),
      commission_bps: bps,
      max_events: maxEvents.trim() === "" ? null : Number(maxEvents),
      max_tickets_per_event: maxTickets.trim() === "" ? null : Number(maxTickets),
      mobile_money_only: mobileOnly,
      features: features.split("\n").map((f) => f.trim()).filter(Boolean),
      is_active: active,
    };
    if (plan.billing !== "NONE") body.fee_amount = feeMinor;
    if (plan.featured === "DAYS") body.featured_days = Number(days);

    setBusy(true);
    setError(null);
    try {
      await api(`/admin/plans/${plan.code}`, { method: "PATCH", body });
      setOpen(false);
      onSaved();
    } catch (err) {
      setError(err instanceof ApiError ? err : new ApiError(0, "Enregistrement impossible."));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="rounded-xl border border-line p-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="font-semibold">
            {plan.name}
            {!plan.is_active ? <span className="ml-2 rounded bg-soft px-2 py-0.5 text-xs font-medium text-muted">Désactivée</span> : null}
          </p>
          <p className="text-sm text-muted">
            {planPrice(plan)} · {planUnit(plan)}
          </p>
        </div>
        <button type="button" className={buttonSecondary} onClick={() => setOpen((o) => !o)} aria-expanded={open}>
          {open ? "Fermer" : "Modifier"}
        </button>
      </div>

      {open ? (
        <form onSubmit={submit} className="mt-5 grid gap-4 sm:grid-cols-2" noValidate>
          {error && Object.keys(error.errors ?? {}).length === 0 ? (
            <div className="sm:col-span-2">
              <Alert tone="error">{error.message}</Alert>
            </div>
          ) : null}
          <Field label="Nom" value={name} onChange={(e) => setName(e.target.value)} error={error?.field("name")} />
          <Field
            label="Commission par billet (%)"
            inputMode="decimal"
            value={commission}
            onChange={(e) => setCommission(e.target.value)}
            error={error?.field("commission_bps")}
          />
          {plan.billing !== "NONE" ? (
            <Field
              label={`Frais ${plan.billing === "MONTHLY" ? "mensuels" : "par événement"} (${plan.fee_currency === "USD" ? "$" : "FC"})`}
              inputMode="decimal"
              value={fee}
              onChange={(e) => setFee(e.target.value)}
              error={error?.field("fee_amount")}
            />
          ) : null}
          {plan.featured === "DAYS" ? (
            <Field
              label="Jours à la une après publication"
              inputMode="numeric"
              value={days}
              onChange={(e) => setDays(e.target.value)}
              error={error?.field("featured_days")}
            />
          ) : null}
          <Field
            label="Événements maximum (vide : illimité)"
            inputMode="numeric"
            value={maxEvents}
            onChange={(e) => setMaxEvents(e.target.value)}
            error={error?.field("max_events")}
          />
          <Field
            label="Billets maximum par événement (vide : illimité)"
            inputMode="numeric"
            value={maxTickets}
            onChange={(e) => setMaxTickets(e.target.value)}
            error={error?.field("max_tickets_per_event")}
          />
          <div className="sm:col-span-2">
            <Field label="Avantages affichés (un par ligne)" error={error?.field("features")}>
              {(control) => <textarea {...control} rows={4} value={features} onChange={(e) => setFeatures(e.target.value)} />}
            </Field>
          </div>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={mobileOnly} onChange={(e) => setMobileOnly(e.target.checked)} />
            Mobile Money uniquement
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} />
            Proposée aux organisateurs
          </label>
          {error?.field("is_active") ? <p className="text-sm text-danger sm:col-span-2">{error.field("is_active")}</p> : null}
          <div className="sm:col-span-2">
            <button type="submit" disabled={busy} className={buttonPrimary}>
              Enregistrer
            </button>
          </div>
        </form>
      ) : null}
    </div>
  );
}
