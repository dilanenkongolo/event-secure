import type { Metadata } from "next";
import { Suspense } from "react";
import { AuthCard } from "@/components/layout/AuthCard";
import { LoginForm } from "@/features/auth/LoginForm";

export const metadata: Metadata = { title: "Connexion" };

export default function Page() {
  return (
    <AuthCard title="Connexion" subtitle="Accédez à vos billets et à votre espace.">
      {/* LoginForm lit ?next= (useSearchParams) : rendu à la requête */}
      <Suspense fallback={<div className="h-72 animate-pulse rounded-lg bg-soft" />}>
        <LoginForm />
      </Suspense>
    </AuthCard>
  );
}
