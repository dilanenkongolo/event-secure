import type { Metadata } from "next";
import { TicketList } from "@/features/tickets/TicketList";

export const metadata: Metadata = { title: "Mes billets" };

export default function Page() {
  return (
    <main className="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
      <h1 className="mb-6 text-3xl font-semibold tracking-tight">Mes billets</h1>
      <TicketList />
    </main>
  );
}
