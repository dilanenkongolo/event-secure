import type { Metadata } from "next";
import { Suspense } from "react";
import { PasswordChangeForm } from "@/features/auth/PasswordChangeForm";
import { SecuritySettings } from "@/features/auth/SecuritySettings";

export const metadata: Metadata = { title: "Sécurité du compte" };

export default function Page() {
  return (
    <main className="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6">
      <h1 className="mb-2 text-3xl font-semibold tracking-tight">Sécurité du compte</h1>
      <p className="mb-8 text-muted">Protégez votre compte contre le vol de mot de passe.</p>
      {/* Lit ?obligatoire= et ?codes_restants= (useSearchParams) : rendu à la requête */}
      <Suspense fallback={<div className="h-64 animate-pulse rounded-2xl bg-soft" />}>
        <SecuritySettings />
      </Suspense>
      <div className="mt-8">
        <PasswordChangeForm />
      </div>
    </main>
  );
}
