"use client";

import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary, buttonSecondary, inputClass, labelClass } from "@/components/ui/styles";
import { api, ApiError } from "@/lib/api-client";
import { localInputToIso, toMinorUnits } from "@/lib/format";
import type { Currency, EventCategory, EventSummary, Plan, PlanCode, Resource, Venue } from "@/types/api";
import { featuredLabel, planPrice, planUnit } from "@/features/home/plans";

type TicketRow = {
  key: number;
  name: string;
  price: string;
  currency: Currency;
  quantity: string;
  maxPerOrder: string;
};

type RowErrors = Record<string, string>;

const newRow = (key: number, name = ""): TicketRow => ({
  key,
  name,
  price: "",
  currency: "CDF",
  quantity: "",
  maxPerOrder: "10",
});

/** Erreurs de l'API pour un type de billet → libellés des colonnes du formulaire. */
function rowErrorsFrom(error: ApiError): RowErrors {
  const map: RowErrors = {};
  const pick = (api: string, field: keyof TicketRow) => {
    const message = error.field(api);
    if (message) map[field] = message;
  };
  pick("name", "name");
  pick("price", "price");
  pick("currency", "currency");
  pick("quantity_total", "quantity");
  pick("max_per_order", "maxPerOrder");
  if (Object.keys(map).length === 0) map.form = error.message;
  return map;
}

export function CreateEventForm() {
  const router = useRouter();
  const nextKey = useRef(2);

  const [venues, setVenues] = useState<Venue[] | null>(null);
  const [categories, setCategories] = useState<EventCategory[] | null>(null);
  const [referenceError, setReferenceError] = useState(false);

  const [rows, setRows] = useState<TicketRow[]>([newRow(1, "Standard")]);
  const [publishNow, setPublishNow] = useState(true);

  const [pending, setPending] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [eventError, setEventError] = useState<ApiError | null>(null);
  const [rowErrors, setRowErrors] = useState<Record<number, RowErrors>>({});

  // Reprise après échec partiel : on ne recrée ni l'événement ni les types déjà enregistrés
  const [createdEvent, setCreatedEvent] = useState<string | null>(null);
  const [createdRows, setCreatedRows] = useState<Set<number>>(new Set());
  const [plans, setPlans] = useState<Plan[]>([]);
  const [planCode, setPlanCode] = useState<PlanCode>("STANDARD");

  useEffect(() => {
    let cancelled = false;
    Promise.all([
      api<{ data: Venue[] }>("/venues"),
      api<{ data: EventCategory[] }>("/event-categories"),
    ])
      .then(([v, c]) => {
        if (cancelled) return;
        setVenues(v.data);
        setCategories(c.data);
      })
      .catch(() => !cancelled && setReferenceError(true));
    // Formules : sans réponse, l'événement est créé en formule Standard
    api<{ data: Plan[] }>("/plans")
      .then((r) => !cancelled && setPlans(r.data))
      .catch(() => undefined);
    return () => {
      cancelled = true;
    };
  }, []);

  function updateRow(key: number, patch: Partial<TicketRow>) {
    setRows((current) => current.map((row) => (row.key === key ? { ...row, ...patch } : row)));
  }

  function addRow() {
    setRows((current) => [...current, newRow(nextKey.current++)]);
  }

  function removeRow(key: number) {
    setRows((current) => current.filter((row) => row.key !== key));
  }

  /** Vérification locale des lignes avant tout appel : montant entier, quantités cohérentes. */
  function validateRows(): Record<number, RowErrors> {
    const errors: Record<number, RowErrors> = {};
    const names = new Set<string>();
    for (const row of rows) {
      const e: RowErrors = {};
      const name = row.name.trim();
      if (name.length < 2) e.name = "Nom requis (2 caractères min.).";
      else if (names.has(name.toLowerCase())) e.name = "Nom déjà utilisé.";
      names.add(name.toLowerCase());
      const price = toMinorUnits(row.price);
      if (price === null || price <= 0) e.price = "Montant invalide (ex. 15000 ou 25,50).";
      const quantity = Number(row.quantity);
      if (!Number.isInteger(quantity) || quantity < 1) e.quantity = "Entier ≥ 1.";
      const max = Number(row.maxPerOrder);
      if (!Number.isInteger(max) || max < 1 || max > 20) e.maxPerOrder = "Entre 1 et 20.";
      else if (Number.isInteger(quantity) && max > quantity) e.maxPerOrder = "Pas plus que la quantité.";
      if (Object.keys(e).length > 0) errors[row.key] = e;
    }
    return errors;
  }

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setFormError(null);
    setEventError(null);

    if (rows.length === 0) {
      setFormError("Ajoutez au moins un type de billet.");
      return;
    }
    const localRowErrors = validateRows();
    setRowErrors(localRowErrors);
    if (Object.keys(localRowErrors).length > 0) return;

    setPending(true);

    // 1. L'événement (brouillon)
    let uuid = createdEvent;
    if (!uuid) {
      try {
        const doors = String(form.get("doors_open_at") ?? "");
        const { data } = await api<Resource<EventSummary>>("/organizer/events", {
          method: "POST",
          body: {
            title: form.get("title"),
            description: form.get("description") || null,
            category: form.get("category"),
            venue: form.get("venue"),
            starts_at: form.get("starts_at") ? localInputToIso(String(form.get("starts_at"))) : null,
            ends_at: form.get("ends_at") ? localInputToIso(String(form.get("ends_at"))) : null,
            doors_open_at: doors ? localInputToIso(doors) : null,
            plan: planCode,
          },
        });
        uuid = data.uuid;
        setCreatedEvent(uuid);
      } catch (caught) {
        const error = caught instanceof ApiError ? caught : new ApiError(0, "Réseau indisponible.");
        setEventError(error);
        if (Object.keys(error.errors).length === 0) setFormError(error.message);
        setPending(false);
        return;
      }
    }

    // 2. Les types de billets
    const done = new Set(createdRows);
    const failures: Record<number, RowErrors> = {};
    for (const row of rows) {
      if (done.has(row.key)) continue;
      try {
        await api(`/organizer/events/${uuid}/ticket-types`, {
          method: "POST",
          body: {
            name: row.name.trim(),
            price: toMinorUnits(row.price),
            currency: row.currency,
            quantity_total: Number(row.quantity),
            max_per_order: Number(row.maxPerOrder),
          },
        });
        done.add(row.key);
      } catch (caught) {
        failures[row.key] = caught instanceof ApiError ? rowErrorsFrom(caught) : { form: "Réseau indisponible." };
      }
    }
    setCreatedRows(done);
    setRowErrors(failures);

    if (Object.keys(failures).length > 0) {
      setFormError("Le brouillon est enregistré, mais certains types de billets sont à corriger. Corrigez-les puis renvoyez le formulaire.");
      setPending(false);
      return;
    }

    // 3. Publication (facultative) ; Premium : frais à payer d'abord, l'événement reste en brouillon
    if (selectedPlan?.billing === "PER_EVENT") {
      router.push(`/organizer?brouillon=${uuid}&erreur=${encodeURIComponent(`Formule ${selectedPlan.name} : réglez les frais pour pouvoir publier.`)}`);
      return;
    }

    if (publishNow) {
      try {
        await api(`/organizer/events/${uuid}/publish`, { method: "POST" });
      } catch (caught) {
        const error = caught instanceof ApiError ? caught : new ApiError(0, "Réseau indisponible.");
        const detail = Object.values(error.errors)[0]?.[0] ?? error.message;
        router.push(`/organizer?brouillon=${uuid}&erreur=${encodeURIComponent(detail)}`);
        return;
      }
    }

    router.push(`/organizer?${publishNow ? "publie" : "brouillon"}=${uuid}`);
  }

  const err = (name: string) => eventError?.field(name);
  const selectedPlan = plans.find((p) => p.code === planCode);
  const eventLocked = createdEvent !== null;

  if (referenceError) {
    return <Alert tone="error">Impossible de charger les lieux et catégories. Rechargez la page.</Alert>;
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-8" noValidate>
      {formError ? <Alert tone="error">{formError}</Alert> : null}

      <fieldset disabled={eventLocked} className="flex flex-col gap-4 rounded-2xl border border-line p-5 disabled:opacity-70">
        <legend className="px-2 text-lg font-semibold">1. L&apos;événement</legend>
        {eventLocked ? <Alert tone="success">Brouillon enregistré : ces informations ne sont plus modifiables ici.</Alert> : null}

        <Field label="Titre" name="title" required maxLength={200} error={err("title")} />

        <Field label="Description" error={err("description")} hint="Texte simple : la mise en forme HTML est retirée.">
          {(control) => <textarea {...control} name="description" rows={4} maxLength={10000} />}
        </Field>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Catégorie" required error={err("category")}>
            {(control) => (
              <select {...control} name="category" required defaultValue="">
                <option value="" disabled>
                  {categories ? "Choisir…" : "Chargement…"}
                </option>
                {categories?.map((c) => (
                  <option key={c.slug} value={c.slug}>
                    {c.name}
                  </option>
                ))}
              </select>
            )}
          </Field>
          <Field label="Lieu" required error={err("venue")}>
            {(control) => (
              <select {...control} name="venue" required defaultValue="">
                <option value="" disabled>
                  {venues ? "Choisir…" : "Chargement…"}
                </option>
                {venues?.map((v) => (
                  <option key={v.uuid} value={v.uuid}>
                    {v.name} ({v.city})
                  </option>
                ))}
              </select>
            )}
          </Field>
        </div>

        <div className="grid gap-4 sm:grid-cols-3">
          <Field label="Début" name="starts_at" type="datetime-local" required error={err("starts_at")} />
          <Field label="Fin" name="ends_at" type="datetime-local" required error={err("ends_at")} />
          <Field label="Ouverture des portes" name="doors_open_at" type="datetime-local" error={err("doors_open_at")} hint="Facultatif." />
        </div>
        <p className="text-xs text-muted">Heures saisies dans le fuseau de votre appareil.</p>

        {plans.length > 0 ? (
          <fieldset className="flex flex-col gap-3">
            <legend className="mb-2 text-sm font-medium">Formule</legend>
            <div className="grid gap-3 sm:grid-cols-2">
              {plans.map((p) => (
                <label
                  key={p.code}
                  className={`flex cursor-pointer flex-col gap-1 rounded-xl border p-4 text-sm ${planCode === p.code ? "border-2 border-brand" : "border-line"}`}
                >
                  <span className="flex items-center gap-2 font-semibold">
                    <input
                      type="radio"
                      name="plan"
                      value={p.code}
                      checked={planCode === p.code}
                      onChange={() => setPlanCode(p.code)}
                      className="accent-brand"
                    />
                    {p.name} · {planPrice(p)}
                  </span>
                  <span className="text-muted">{planUnit(p)}</span>
                  {featuredLabel(p) ? <span className="text-brand">{featuredLabel(p)}</span> : null}
                  {p.max_tickets_per_event ? <span className="text-muted">{p.max_tickets_per_event} billets maximum</span> : null}
                </label>
              ))}
            </div>
            {err("plan") ? <p className="text-sm text-danger">{err("plan")}</p> : null}
            {selectedPlan?.billing === "PER_EVENT" ? (
              <Alert>Les frais de la formule {selectedPlan.name} sont à régler avant la publication : l&apos;événement est d&apos;abord enregistré en brouillon.</Alert>
            ) : null}
            {selectedPlan?.billing === "MONTHLY" ? (
              <Alert>La publication demande un abonnement actif (souscription depuis votre espace organisateur).</Alert>
            ) : null}
          </fieldset>
        ) : null}
      </fieldset>

      <fieldset className="flex flex-col gap-4 rounded-2xl border border-line p-5">
        <legend className="px-2 text-lg font-semibold">2. Types de billets</legend>
        <p className="text-sm text-muted">
          Une commande ne mélange pas deux devises. Le prix d&apos;un type devient définitif dès la première vente.
        </p>

        {rows.map((row, index) => {
          const e = rowErrors[row.key] ?? {};
          const saved = createdRows.has(row.key);
          return (
            <div key={row.key} className="grid gap-3 rounded-xl bg-soft p-4 sm:grid-cols-[2fr_1.3fr_1fr_1fr_1fr_auto] sm:items-start">
              {e.form ? (
                <p role="alert" className="text-sm text-danger sm:col-span-6">
                  {e.form}
                </p>
              ) : null}
              <RowInput label="Nom" value={row.name} disabled={saved} error={e.name} placeholder="VIP, Standard…"
                onChange={(v) => updateRow(row.key, { name: v })} index={index} />
              <RowInput label="Prix" value={row.price} disabled={saved} error={e.price} placeholder="15000" inputMode="decimal"
                onChange={(v) => updateRow(row.key, { price: v })} index={index} />
              <div className="flex flex-col gap-1.5">
                <label className={labelClass} htmlFor={`currency-${row.key}`}>
                  Devise
                </label>
                <select id={`currency-${row.key}`} className={inputClass} value={row.currency} disabled={saved}
                  onChange={(ev) => updateRow(row.key, { currency: ev.target.value as Currency })}>
                  <option value="CDF">CDF</option>
                  <option value="USD">USD</option>
                </select>
              </div>
              <RowInput label="Quantité" value={row.quantity} disabled={saved} error={e.quantity} inputMode="numeric"
                onChange={(v) => updateRow(row.key, { quantity: v })} index={index} />
              <RowInput label="Max / cmd" value={row.maxPerOrder} disabled={saved} error={e.maxPerOrder} inputMode="numeric"
                onChange={(v) => updateRow(row.key, { maxPerOrder: v })} index={index} />
              <div className="flex h-full items-end pb-0.5">
                {saved ? (
                  <span className="text-xs font-medium text-brand">Enregistré</span>
                ) : rows.length > 1 ? (
                  <button type="button" onClick={() => removeRow(row.key)} className="text-sm text-danger hover:underline"
                    aria-label={`Retirer le type de billet ${index + 1}`}>
                    Retirer
                  </button>
                ) : null}
              </div>
            </div>
          );
        })}

        <button type="button" onClick={addRow} className={`${buttonSecondary} self-start`}>
          + Ajouter un type de billet
        </button>
      </fieldset>

      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={publishNow} onChange={(e) => setPublishNow(e.target.checked)} className="size-4 accent-brand" />
          Publier immédiatement (sinon, l&apos;événement reste en brouillon)
        </label>
        <button type="submit" className={buttonPrimary} disabled={pending || !venues || !categories}>
          {pending ? "Enregistrement…" : publishNow ? "Créer et publier" : "Créer le brouillon"}
        </button>
      </div>
    </form>
  );
}

type RowInputProps = {
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  disabled?: boolean;
  placeholder?: string;
  inputMode?: "decimal" | "numeric";
  index: number;
};

function RowInput({ label, value, onChange, error, disabled, placeholder, inputMode, index }: RowInputProps) {
  return (
    <div className="flex flex-col gap-1.5">
      <label className={labelClass}>
        {label}
        <span className="sr-only"> du type de billet {index + 1}</span>
        <input
          className={`${inputClass} mt-1.5`}
          value={value}
          disabled={disabled}
          placeholder={placeholder}
          inputMode={inputMode}
          aria-invalid={!!error}
          onChange={(e) => onChange(e.target.value)}
        />
      </label>
      {error ? <p className="text-xs text-danger">{error}</p> : null}
    </div>
  );
}
