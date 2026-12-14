import type { Metadata } from "next";
import Link from "next/link";
import { buttonPrimary, buttonSecondary } from "@/components/ui/styles";

export const metadata: Metadata = { title: "Accueil" };

const GUARANTEES = [
  { title: "Billets nominatifs", text: "Le nom du participant est imprimé et vérifié à l'entrée." },
  { title: "QR Code signé", text: "Signature Ed25519 : un billet fabriqué est refusé." },
  { title: "Une seule entrée", text: "Chaque billet n'est validé qu'une fois, même scanné deux fois." },
];

export default function Page() {
  return (
    <main className="flex flex-1 flex-col">
      <section className="bg-brand">
        <div className="on-brand mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-20 sm:px-6">
          <h1 className="max-w-2xl text-4xl font-semibold tracking-tight sm:text-5xl">
            Des billets qu&apos;on ne peut ni copier ni falsifier.
          </h1>
          <p className="max-w-xl text-lg opacity-85">
            Concerts, conférences et matchs en République démocratique du Congo. Paiement par Mobile Money ou carte.
          </p>
          <div className="flex flex-wrap gap-3">
            <Link href="/evenements" className={`${buttonSecondary} border-transparent`}>
              Voir les événements
            </Link>
          </div>
        </div>
      </section>
      <section className="mx-auto grid w-full max-w-6xl gap-5 px-4 py-14 sm:grid-cols-3 sm:px-6">
        {GUARANTEES.map((g) => (
          <div key={g.title} className="rounded-2xl border border-line p-6">
            <h2 className="mb-1 font-semibold">{g.title}</h2>
            <p className="text-sm text-muted">{g.text}</p>
          </div>
        ))}
      </section>
      <section className="mx-auto w-full max-w-6xl px-4 pb-16 sm:px-6">
        <div className="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-soft p-6">
          <p className="font-medium">Vous organisez un événement ?</p>
          <Link href="/inscription" className={buttonPrimary}>
            Créer un compte
          </Link>
        </div>
      </section>
    </main>
  );
}
