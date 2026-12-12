import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Accueil" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Accueil"
      description="Billetterie sécurisée pour les événements en République démocratique du Congo."
    />
  );
}
