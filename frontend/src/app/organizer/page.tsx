import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Espace organisateur" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Espace organisateur"
      description="Tableau de bord, événements et agents de contrôle."
    />
  );
}
