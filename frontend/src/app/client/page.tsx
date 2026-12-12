import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Espace client" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Espace client"
      description="Panier, paiement, commandes et billets."
    />
  );
}
