import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Mot de passe oublié" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Mot de passe oublié"
      description="Réinitialisation du mot de passe par e-mail."
    />
  );
}
