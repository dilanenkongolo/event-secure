import type { Metadata } from "next";
import { AuthCard } from "@/components/layout/AuthCard";
import { RegisterForm } from "@/features/auth/RegisterForm";

export const metadata: Metadata = { title: "Créer un compte" };

export default function Page() {
  return (
    <AuthCard title="Créer un compte" subtitle="Achetez vos billets nominatifs en quelques minutes.">
      <RegisterForm />
    </AuthCard>
  );
}
