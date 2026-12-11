import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Administration" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Administration"
      description="Utilisateurs, organisateurs, paiements et journal d'audit."
    />
  );
}
