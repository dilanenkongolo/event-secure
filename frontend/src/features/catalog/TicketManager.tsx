"use client";

import { useCallback, useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary, buttonSecondary, inputClass } from "@/components/ui/styles";
import { ApiError, api } from "@/lib/api-client";
import { formatMoney, toMinorUnits } from "@/lib/format";
import type { Currency, EventSummary, Resource, TicketType } from "@/types/api";

/**
 * Billets d'un événement côté organisateur : remise en vente à tout moment jusqu'à la fin
 * de l'événement. Une quantité ne descend jamais sous les billets vendus ou réservés
 * (refusé par l'API, sous verrou, et par la base).
 */
export function TicketManager({ eventUuid }: { eventUuid: string }) {
  const [event, setEvent] = useState<EventSummary | null>(null);
  const [types, setTypes] = useState<TicketType[] | undefined>();
  const [error, setError] = useState<string | null>(null);
  const url = `/organizer/events/${eventUuid}/ticket-types`;

  const load = useCallback(
    () =>
      Promise.all([api<Resource<EventSummary>>(`/organizer/events/${eventUuid}`), api<{ data: TicketType[] }>(url)])
        .then(([e, t]) => {
          setEvent(e.data);
          setTypes(t.data);
        })
        .catch((e) => setError(e instanceof ApiError ? e.message : "Chargement impossible.")),
    [eventUuid, url],
  );

  useEffect(() => {
    load();
  }, [load]);

  if (types === undefined || event === null) {
    return error ? <Alert tone="error">{error}</Alert> : <div className="h-64 animate-pulse rounded-2xl bg-soft" />;
  }

  const editable = (event.status === "DRAFT" || event.status === "PUBLISHED") && event.phase !== "ENDED";

  return (
    <div className="flex flex-col gap-6">
      <div>
        <h2 className="text-xl font-semibold">{event.title}</h2>
        {editable ? (
          <p className="text-sm text-muted">
            Vous pouvez remettre des billets en vente jusqu’à la fin de l’événement, même pendant son déroulement.
          </p>
        ) : (
          <Alert>Cet événement est terminé ou annulé : ses billets ne peuvent plus être modifiés.</Alert>
        )}
      </div>

      <ul className="flex flex-col gap-3">
        {types.map((type) => (
          <TicketRow key={type.uuid} type={type} url={`${url}/${type.uuid}`} editable={editable} onSaved={load} />
        ))}
      </ul>

      {editable ? <NewTicketType url={url} onCreated={load} /> : null}
    </div>
  );
}

function TicketRow({ type, url, editable, onSaved }: { type: TicketType; url: string; editable: boolean; onSaved: () => void }) {
  const sold = type.quantity_sold ?? 0;
  const reserved = type.quantity_reserved ?? 0;
  const total = type.quantity_total ?? 0;
  const floor = sold + reserved;

  const [add, setAdd] = useState("");
  const [setTo, setSetTo] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function save(quantity: number) {
    setBusy(true);
    setError(null);
    try {
      await api(url, { method: "PATCH", body: { quantity_total: quantity } });
      setAdd("");
      setSetTo("");
      onSaved();
    } catch (e) {
      setError(e instanceof ApiError ? (e.field("quantity_total") ?? e.field("max_per_order") ?? e.message) : "Enregistrement impossible.");
    } finally {
      setBusy(false);
    }
  }

  const addValue = Number(add);
  const setValue = Number(setTo);

  return (
    <li className="flex flex-col gap-3 rounded-2xl border border-line p-4">
      <div className="flex flex-wrap items-baseline gap-x-4 gap-y-1">
        <span className="font-semibold">{type.name}</span>
        <span className="text-sm text-muted">{formatMoney(type.price, type.currency)}</span>
        <span className="ml-auto text-sm">
          <strong>{sold}</strong> vendus
          {reserved > 0 ? ` · ${reserved} en cours de paiement` : ""} · <strong>{type.available}</strong> disponibles sur {total}
        </span>
      </div>
      {type.available === 0 ? <p className="text-sm font-medium text-danger">Complet</p> : null}

      {editable ? (
        <div className="flex flex-wrap items-end gap-3">
          <form
            className="flex items-end gap-2"
            onSubmit={(e) => {
              e.preventDefault();
              if (Number.isInteger(addValue) && addValue > 0) save(total + addValue);
            }}
          >
            <label className="flex flex-col gap-1 text-sm">
              Ajouter des billets
              <input
                type="number"
                min={1}
                inputMode="numeric"
                value={add}
                onChange={(e) => setAdd(e.target.value)}
                className={`${inputClass} w-28`}
                aria-label={`Billets à ajouter pour ${type.name}`}
              />
            </label>
            <button type="submit" className={buttonPrimary} disabled={busy || !(addValue > 0)}>
              Ajouter
            </button>
          </form>
          <form
            className="flex items-end gap-2"
            onSubmit={(e) => {
              e.preventDefault();
              if (Number.isInteger(setValue) && setValue >= floor) save(setValue);
            }}
          >
            <label className="flex flex-col gap-1 text-sm">
              Quantité totale (min. {Math.max(floor, 1)})
              <input
                type="number"
                min={Math.max(floor, 1)}
                inputMode="numeric"
                value={setTo}
                onChange={(e) => setSetTo(e.target.value)}
                placeholder={String(total)}
                className={`${inputClass} w-28`}
                aria-label={`Quantité totale pour ${type.name}`}
              />
            </label>
            <button type="submit" className={buttonSecondary} disabled={busy || setTo === "" || setValue < Math.max(floor, 1)}>
              Modifier
            </button>
          </form>
        </div>
      ) : null}
      {error ? <Alert tone="error">{error}</Alert> : null}
    </li>
  );
}

function NewTicketType({ url, onCreated }: { url: string; onCreated: () => void }) {
  const empty = { name: "", price: "", currency: "CDF" as Currency, quantity: "" };
  const [form, setForm] = useState(empty);
  const [error, setError] = useState<ApiError | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const price = toMinorUnits(form.price);
    if (price === null) {
      setError(new ApiError(422, "Prix invalide.", { price: ["Prix invalide (ex. 15000 ou 25,50)."] }));
      return;
    }
    setBusy(true);
    setError(null);
    try {
      await api(url, {
        method: "POST",
        body: { name: form.name.trim(), price, currency: form.currency, quantity_total: Number(form.quantity) },
      });
      setForm(empty);
      onCreated();
    } catch (err) {
      setError(err instanceof ApiError ? err : new ApiError(0, "Création impossible."));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} className="flex flex-col gap-4 rounded-2xl border border-dashed border-line p-4" noValidate>
      <h3 className="font-semibold">Nouveau type de billet</h3>
      {error && Object.keys(error.errors).length === 0 ? <Alert tone="error">{error.message}</Alert> : null}
      <div className="grid gap-3 sm:grid-cols-4">
        <Field label="Nom" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} error={error?.field("name")} />
        <Field
          label="Prix"
          required
          inputMode="decimal"
          value={form.price}
          onChange={(e) => setForm({ ...form, price: e.target.value })}
          error={error?.field("price")}
        />
        <Field label="Devise" error={error?.field("currency")}>
          {(control) => (
            <select {...control} value={form.currency} onChange={(e) => setForm({ ...form, currency: e.target.value as Currency })}>
              <option value="CDF">CDF</option>
              <option value="USD">USD</option>
            </select>
          )}
        </Field>
        <Field
          label="Quantité"
          required
          type="number"
          min={1}
          value={form.quantity}
          onChange={(e) => setForm({ ...form, quantity: e.target.value })}
          error={error?.field("quantity_total")}
        />
      </div>
      <button type="submit" className={`${buttonPrimary} self-start`} disabled={busy}>
        {busy ? "Création…" : "Créer et mettre en vente"}
      </button>
    </form>
  );
}
