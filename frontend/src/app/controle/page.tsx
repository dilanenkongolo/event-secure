import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Contrôle des billets" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Contrôle des billets"
      description="Écran de scan des agents à l'entrée."
    />
  );
}
