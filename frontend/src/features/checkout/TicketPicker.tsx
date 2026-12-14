"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary, buttonSecondary } from "@/components/ui/styles";
import { useAuth } from "@/features/auth/AuthProvider";
import { ApiError, api } from "@/lib/api-client";
import { formatMoney } from "@/lib/format";
import type { Order, Resource, TicketType } from "@/types/api";

/** Doit rester aligné sur payments.orders.max_tickets_per_order (l'API fait foi). */
const MAX_PER_ORDER = 10;

type Props = { eventUuid: string; ticketTypes: TicketType[] };

/**
 * Choix des billets et du nom de chaque participant. Le navigateur n'envoie que
 * des identifiants et des noms : le prix et le total sont calculés par le serveur.
 */
export function TicketPicker({ eventUuid, ticketTypes }: Props) {
  const { user } = useAuth();
  const router = useRouter();
  const [quantities, setQuantities] = useState<Record<string, number>>({});
  const [names, setNames] = useState<Record<string, string[]>>({});
  const [error, setError] = useState<ApiError | null>(null);
  const [busy, setBusy] = useState(false);

  const onSale = ticketTypes.filter((t) => t.on_sale);
  const selected = onSale.filter((t) => (quantities[t.uuid] ?? 0) > 0);
  const count = selected.reduce((n, t) => n + quantities[t.uuid], 0);
  const currencies = new Set(selected.map((t) => t.currency));
  const total = selected.reduce((sum, t) => sum + t.price * quantities[t.uuid], 0);

  function setQuantity(type: TicketType, value: number) {
    const max = Math.min(type.max_per_order, type.available, MAX_PER_ORDER);
    const quantity = Math.max(0, Math.min(max, value));
    setQuantities((q) => ({ ...q, [type.uuid]: quantity }));
    setNames((n) => ({ ...n, [type.uuid]: Array.from({ length: quantity }, (_, i) => n[type.uuid]?.[i] ?? "") }));
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      const items = selected.flatMap((t) =>
        names[t.uuid].map((attendee_name) => ({ ticket_type: t.uuid, attendee_name: attendee_name.trim() })),
      );
      const { data } = await api<Resource<Order>>("/orders", { method: "POST", body: { event: eventUuid, items } });
      router.push(`/commandes/${data.uuid}`);
    } catch (err) {
      setError(err instanceof ApiError ? err : new ApiError(0, "Connexion impossible. Réessayez."));
      setBusy(false);
    }
  }

  if (ticketTypes.length === 0) {
    return <p className="text-sm text-muted">Aucun billet n’est encore proposé pour cet événement.</p>;
  }

  // Erreurs par nom de participant : clé « items.N.attendee_name », N étant l'ordre d'envoi
  const offsets: Record<string, number> = {};
  selected.reduce((offset, t) => {
    offsets[t.uuid] = offset;
    return offset + quantities[t.uuid];
  }, 0);
  const errors = Object.entries(error?.errors ?? {}).filter(([k]) => !k.endsWith("attendee_name")).flatMap(([, v]) => v);

  return (
    <form onSubmit={submit} className="flex flex-col gap-4">
      <ul className="divide-y divide-line rounded-2xl border border-line">
        {ticketTypes.map((type) => {
          const quantity = quantities[type.uuid] ?? 0;
          const max = Math.min(type.max_per_order, type.available, MAX_PER_ORDER);
          return (
            <li key={type.uuid} className="flex flex-col gap-3 p-4">
              <div className="flex flex-wrap items-center gap-3">
                <div className="flex flex-col">
                  <span className="font-medium">{type.name}</span>
                  <span className="text-xs text-muted">
                    {type.on_sale
                      ? `${type.available} place(s) disponible(s) · ${type.max_per_order} max. par commande`
                      : type.available > 0
                        ? "Hors période de vente"
                        : "Complet"}
                  </span>
                </div>
                <span className="ml-auto text-lg font-semibold">{formatMoney(type.price, type.currency)}</span>
                {type.on_sale && user ? (
                  <div className="flex items-center gap-2" role="group" aria-label={`Nombre de billets ${type.name}`}>
                    <button
                      type="button"
                      className={`${buttonSecondary} size-9 px-0`}
                      onClick={() => setQuantity(type, quantity - 1)}
                      disabled={quantity === 0 || busy}
                      aria-label="Retirer un billet"
                    >
                      −
                    </button>
                    <span className="w-6 text-center font-medium tabular-nums" aria-live="polite">
                      {quantity}
                    </span>
                    <button
                      type="button"
                      className={`${buttonSecondary} size-9 px-0`}
                      onClick={() => setQuantity(type, quantity + 1)}
                      disabled={quantity >= max || count >= MAX_PER_ORDER || busy}
                      aria-label="Ajouter un billet"
                    >
                      +
                    </button>
                  </div>
                ) : null}
              </div>
              {quantity > 0 ? (
                <div className="grid gap-3 rounded-xl bg-soft p-3 sm:grid-cols-2">
                  {names[type.uuid].map((name, i) => {
                    const fieldError = error?.field(`items.${(offsets[type.uuid] ?? 0) + i}.attendee_name`);
                    return (
                      <Field
                        key={i}
                        label={`Participant ${i + 1}`}
                        required
                        value={name}
                        maxLength={100}
                        autoComplete="name"
                        error={fieldError}
                        onChange={(e) =>
                          setNames((n) => ({
                            ...n,
                            [type.uuid]: n[type.uuid].map((v, j) => (j === i ? e.target.value : v)),
                          }))
                        }
                      />
                    );
                  })}
                </div>
              ) : null}
            </li>
          );
        })}
      </ul>

      {user === null ? (
        <Alert>
          <Link href={`/connexion?next=${encodeURIComponent(`/evenements/${eventUuid}`)}`} className="font-medium underline">
            Connectez-vous
          </Link>{" "}
          pour réserver vos billets.
        </Alert>
      ) : null}

      {currencies.size > 1 ? <Alert tone="error">Une commande ne peut contenir qu’une seule devise.</Alert> : null}
      {error && (errors.length > 0 || Object.keys(error.errors).length === 0) ? (
        <Alert tone="error">{errors[0] ?? error.message}</Alert>
      ) : null}

      {count > 0 ? (
        <div className="flex flex-wrap items-center gap-4">
          <p className="text-sm text-muted">
            {count} billet(s) · total estimé{" "}
            <strong className="text-foreground">
              {currencies.size === 1 ? formatMoney(total, selected[0].currency) : "—"}
            </strong>
          </p>
          <button type="submit" className={`${buttonPrimary} ml-auto`} disabled={busy || currencies.size > 1}>
            {busy ? "Réservation…" : "Réserver et payer"}
          </button>
        </div>
      ) : null}
      <p className="text-xs text-muted">Les places sont bloquées 15 minutes, le temps de payer.</p>
    </form>
  );
}
