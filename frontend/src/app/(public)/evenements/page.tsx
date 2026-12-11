import type { Metadata } from "next";
import { PagePlaceholder } from "@/components/layout/PagePlaceholder";

export const metadata: Metadata = { title: "Événements" };

export default function Page() {
  return (
    <PagePlaceholder
      title="Événements"
      description="Catalogue des événements publiés."
    />
  );
}
