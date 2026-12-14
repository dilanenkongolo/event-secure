import type { Metadata } from "next";
import { Suspense } from "react";
import { AuthCard } from "@/components/layout/AuthCard";
import { MfaVerifyForm } from "@/features/auth/MfaVerifyForm";

export const metadata: Metadata = { title: "Double authentification" };

export default function Page() {
  return (
    <AuthCard title="Double authentification" subtitle="Saisissez le code affiché par votre application d'authentification.">
      {/* Le formulaire lit ?next= (useSearchParams) : rendu à la requête */}
      <Suspense fallback={<div className="h-56 animate-pulse rounded-lg bg-soft" />}>
        <MfaVerifyForm />
      </Suspense>
    </AuthCard>
  );
}
