import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { TicketDetail } from "@/features/tickets/TicketDetail";

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export const metadata: Metadata = { title: "Billet", robots: { index: false } };

export default function Page({ params }: PageProps<"/billets/[uuid]">) {
  return (
    <main className="mx-auto w-full max-w-md px-4 py-10 sm:px-6">
      <Suspense fallback={<div className="h-[32rem] animate-pulse rounded-2xl bg-soft" />}>
        <Detail params={params} />
      </Suspense>
    </main>
  );
}

async function Detail({ params }: { params: PageProps<"/billets/[uuid]">["params"] }) {
  const { uuid } = await params;
  if (!UUID.test(uuid)) notFound();

  return <TicketDetail uuid={uuid} />;
}
