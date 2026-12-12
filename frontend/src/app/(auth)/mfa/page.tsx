import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Vérification en deux étapes" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Vérification en deux étapes"
      description="Saisie du code d'authentification."
    />
  );
}
