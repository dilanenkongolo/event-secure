import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { OrderDetail } from "@/features/checkout/OrderDetail";

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export const metadata: Metadata = { title: "Commande" };

export default function Page({ params }: PageProps<"/commandes/[uuid]">) {
  return (
    <main className="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6">
      {/* Paramètres de route et ?retour= ne sont connus qu'à la requête */}
      <Suspense fallback={<div className="h-96 animate-pulse rounded-2xl bg-soft" />}>
        <Detail params={params} />
      </Suspense>
    </main>
  );
}

async function Detail({ params }: { params: PageProps<"/commandes/[uuid]">["params"] }) {
  const { uuid } = await params;
  if (!UUID.test(uuid)) notFound();

  return <OrderDetail uuid={uuid} />;
}
