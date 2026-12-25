import type { Metadata } from "next";
import { ExchangeRateAdmin } from "@/features/admin/ExchangeRateAdmin";
import { PlanAdmin } from "@/features/admin/PlanAdmin";
import { PlanChargeAdmin } from "@/features/admin/PlanChargeAdmin";

export const metadata: Metadata = { title: "Administration" };

export default function Page() {
  return (
    <main className="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
      <h1 className="mb-2 text-3xl font-semibold tracking-tight">Administration</h1>
      <p className="mb-8 text-muted">Paramètres de paiement et formules de la plateforme.</p>
      <div className="flex flex-col gap-8">
        <ExchangeRateAdmin />
        <PlanChargeAdmin />
        <PlanAdmin />
      </div>
    </main>
  );
}
