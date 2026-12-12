import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Connexion" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Connexion"
      description="Connexion à votre compte."
    />
  );
}
