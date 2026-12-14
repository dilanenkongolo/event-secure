import type { Metadata } from "next";
import { Suspense } from "react";
import { FakeCheckout } from "@/features/checkout/FakeCheckout";

export const metadata: Metadata = { title: "Simulateur de paiement", robots: { index: false } };

export default function Page() {
  return (
    <main className="mx-auto w-full max-w-lg px-4 py-10 sm:px-6">
      <h1 className="mb-6 text-2xl font-semibold tracking-tight">Paiement</h1>
      <Suspense fallback={<div className="h-64 animate-pulse rounded-2xl bg-soft" />}>
        <FakeCheckout />
      </Suspense>
    </main>
  );
}
