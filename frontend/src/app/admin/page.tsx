import type { Metadata } from "next";
import { ExchangeRateAdmin } from "@/features/admin/ExchangeRateAdmin";

export const metadata: Metadata = { title: "Administration" };

export default function Page() {
  return (
    <main className="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
      <h1 className="mb-2 text-3xl font-semibold tracking-tight">Administration</h1>
      <p className="mb-8 text-muted">Paramètres de paiement de la plateforme.</p>
      <ExchangeRateAdmin />
    </main>
  );
}
