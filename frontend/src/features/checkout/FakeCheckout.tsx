"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonPrimary, buttonSecondary } from "@/components/ui/styles";
import { useSignedIn } from "@/features/checkout/useSignedIn";
import { api } from "@/lib/api-client";
import { formatMoney, safeInternalPath } from "@/lib/format";
import type { Currency } from "@/types/api";

type Session = {
  transaction: string;
  /** Commande de billets, ou null pour un frais de formule (Premium, abonnement). */
  order: string | null;
  return_path: string;
  reference: string;
  method: string;
  amount: number;
  currency: Currency;
  status: string;
};

/**
 * Page de paiement simulée (passerelle « fake », développement uniquement).
 * Elle joue le rôle de la page CinetPay : la décision part en notification signée vers l'API.
 */
export function FakeCheckout() {
  const user = useSignedIn();
  const router = useRouter();
  const transaction = useSearchParams().get("transaction") ?? "";
  const [session, setSession] = useState<Session | null | undefined>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!user || !/^[A-Z0-9]{10,64}$/.test(transaction)) return;
    let cancelled = false;
    api<{ data: Session }>(`/dev/fake-gateway/${transaction}`)
      .then(({ data }) => !cancelled && setSession(data))
      .catch(() => !cancelled && setSession(null));
    return () => {
      cancelled = true;
    };
  }, [user, transaction]);

  async function decide(outcome: "accept" | "refuse") {
    setBusy(true);
    setError(null);
    try {
      const { data } = await api<{ data: { order: string | null; return_path: string } }>(`/dev/fake-gateway/${transaction}`, {
        method: "POST",
        body: { outcome },
      });
      router.push(safeInternalPath(data.return_path, data.order ? `/commandes/${data.order}?retour=1` : "/organizer"));
    } catch (e) {
      setError(e instanceof Error ? e.message : "Échec de la simulation.");
      setBusy(false);
    }
  }

  if (session === null || (user && !/^[A-Z0-9]{10,64}$/.test(transaction))) {
    return <Alert tone="error">Transaction introuvable (le simulateur n’existe qu’en développement).</Alert>;
  }
  if (session === undefined) return <div className="h-64 animate-pulse rounded-2xl bg-soft" />;

  return (
    <div className="flex flex-col gap-5 rounded-2xl border-2 border-dashed border-line p-6">
      <Alert>Simulateur de paiement — environnement de développement, aucun argent réel.</Alert>
      <dl className="grid grid-cols-2 gap-2 text-sm">
        <dt className="text-muted">Commande</dt>
        <dd className="font-medium">{session.reference}</dd>
        <dt className="text-muted">Moyen</dt>
        <dd className="font-medium">{session.method.replace("_", " ")}</dd>
        <dt className="text-muted">Montant</dt>
        <dd className="text-lg font-semibold">{formatMoney(session.amount, session.currency)}</dd>
      </dl>
      {error ? <Alert tone="error">{error}</Alert> : null}
      {session.status === "PENDING" ? (
        <div className="flex flex-wrap gap-3">
          <button type="button" className={buttonPrimary} disabled={busy} onClick={() => decide("accept")}>
            Confirmer le paiement
          </button>
          <button type="button" className={buttonSecondary} disabled={busy} onClick={() => decide("refuse")}>
            Refuser
          </button>
        </div>
      ) : (
        <Alert>Cette transaction est déjà traitée ({session.status}).</Alert>
      )}
    </div>
  );
}
