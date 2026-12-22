import Link from "next/link";
import { Logo } from "@/components/layout/Logo";

const COLUMNS = [
  {
    title: "Acheteurs",
    links: [
      { href: "/evenements", label: "Événements" },
      { href: "/billets", label: "Mes billets" },
      { href: "/commandes", label: "Mes commandes" },
    ],
  },
  {
    title: "Organisateurs",
    links: [
      { href: "/organizer/evenements/nouveau", label: "Créer mon événement" },
      { href: "/#tarifs", label: "Tarifs" },
      { href: "/controle", label: "Contrôle des entrées" },
    ],
  },
  {
    title: "Confiance",
    links: [
      { href: "/compte/securite", label: "Sécurité du compte" },
      { href: "/#garanties", label: "Nos garanties" },
    ],
  },
];

export function SiteFooter() {
  return (
    <footer className="bg-navy text-sm text-slate-300">
      <div className="mx-auto flex w-full max-w-6xl flex-wrap justify-between gap-10 px-4 pb-8 pt-14 sm:px-6">
        <div className="max-w-xs">
          <Logo />
          <p className="mt-3">Billetterie électronique sécurisée pour les événements en République démocratique du Congo.</p>
        </div>
        {COLUMNS.map((col) => (
          <nav key={col.title} aria-label={col.title} className="flex flex-col gap-2">
            <p className="font-semibold text-white">{col.title}</p>
            {col.links.map((l) => (
              <Link key={l.href} href={l.href} className="hover:text-white hover:underline">
                {l.label}
              </Link>
            ))}
          </nav>
        ))}
      </div>
      <div className="mx-auto flex w-full max-w-6xl flex-wrap justify-between gap-3 border-t border-navy-line px-4 py-6 text-slate-400 sm:px-6">
        <span>© EVENT SECURE</span>
        <span>Achetez uniquement sur le site officiel. Nous ne demandons jamais de paiement par transfert direct.</span>
      </div>
    </footer>
  );
}
