import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Inscription" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Inscription"
      description="Création d'un compte client."
    />
  );
}
