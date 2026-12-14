import { formatDateTime, formatTime } from "@/lib/format";
import type { ScanVerdict } from "@/types/api";

export type Outcome = ScanVerdict | { result: "OFFLINE"; message: string };

const styles: Record<Outcome["result"], { box: string; title: string }> = {
  ACCEPTED: { box: "bg-emerald-600 text-white", title: "ENTRÉE AUTORISÉE" },
  ALREADY_USED: { box: "bg-red-600 text-white", title: "DÉJÀ UTILISÉ" },
  INVALID: { box: "bg-red-600 text-white", title: "BILLET NON RECONNU" },
  CANCELLED: { box: "bg-red-600 text-white", title: "BILLET ANNULÉ" },
  WRONG_EVENT: { box: "bg-amber-500 text-black", title: "AUTRE ÉVÉNEMENT" },
  NOT_ASSIGNED: { box: "bg-red-600 text-white", title: "NON AFFECTÉ" },
  OFFLINE: { box: "bg-zinc-700 text-white", title: "VÉRIFICATION IMPOSSIBLE" },
};

/**
 * Plein écran coloré, lisible à un mètre : l'agent décide en un coup d'œil.
 */
export function VerdictScreen({ outcome, onNext }: { outcome: Outcome; onNext: () => void }) {
  const style = styles[outcome.result];
  const verdict = outcome.result === "OFFLINE" ? null : outcome;

  return (
    <button
      type="button"
      onClick={onNext}
      className={`flex min-h-80 w-full flex-col items-center justify-center gap-3 rounded-2xl p-6 text-center ${style.box}`}
      aria-live="assertive"
    >
      <span className="text-3xl font-black tracking-tight sm:text-4xl">{style.title}</span>
      {verdict?.ticket ? (
        <>
          <span className="text-2xl font-semibold">{verdict.ticket.attendee_name}</span>
          <span className="text-lg">
            {verdict.ticket.category} · <span className="font-mono">{verdict.ticket.reference}</span>
          </span>
        </>
      ) : null}
      {verdict?.first_scan ? (
        <span>
          Premier passage à {formatTime(verdict.first_scan.scanned_at)} · {verdict.first_scan.gate}
          {verdict.first_scan.controller ? ` · ${verdict.first_scan.controller}` : ""}
        </span>
      ) : null}
      {verdict?.event?.title ? (
        <span>
          Billet pour : {verdict.event.title}
          {verdict.event.starts_at ? ` (${formatDateTime(verdict.event.starts_at)})` : ""}
        </span>
      ) : null}
      <span className="text-sm opacity-90">{outcome.message}</span>
      <span className="mt-2 text-xs uppercase tracking-widest opacity-75">Toucher pour scanner le suivant</span>
    </button>
  );
}
