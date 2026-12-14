import type { Metadata } from "next";
import { ScanConsole } from "@/features/scan/ScanConsole";

export const metadata: Metadata = { title: "Contrôle des billets", robots: { index: false } };

export default function Page() {
  return (
    <main className="mx-auto w-full max-w-lg px-4 py-8 sm:px-6">
      <h1 className="mb-4 text-2xl font-semibold tracking-tight">Contrôle des billets</h1>
      <ScanConsole />
    </main>
  );
}
