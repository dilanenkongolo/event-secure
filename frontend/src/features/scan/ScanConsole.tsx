"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useRef, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonPrimary, buttonSecondary, inputClass, labelClass } from "@/components/ui/styles";
import { needsMfaSetup, useAuth } from "@/features/auth/AuthProvider";
import { QrScanner } from "@/features/scan/QrScanner";
import { type Outcome, VerdictScreen } from "@/features/scan/VerdictScreen";
import { ApiError, api } from "@/lib/api-client";
import { formatDateTime, formatTime } from "@/lib/format";
import type { ControllerEvent, ScanHistoryItem, ScanResult, ScanVerdict } from "@/types/api";

/** Un même QR lu plusieurs fois de suite par la caméra n'est envoyé qu'une fois. */
const SAME_CODE_COOLDOWN_MS = 4000;
/** Retour automatique à la caméra après une entrée acceptée. */
const AUTO_NEXT_MS = 2500;

const historyLabel: Record<ScanResult, string> = {
  ACCEPTED: "Accepté",
  ALREADY_USED: "Déjà utilisé",
  INVALID: "Non reconnu",
  WRONG_EVENT: "Autre événement",
  CANCELLED: "Annulé",
  NOT_ASSIGNED: "Non affecté",
};

export function ScanConsole() {
  const { user } = useAuth();
  const router = useRouter();
  const pathname = usePathname();
  const [events, setEvents] = useState<ControllerEvent[] | undefined>();
  const [selected, setSelected] = useState<ControllerEvent | null>(null);
  const [gate, setGate] = useState("");
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (user === null) router.replace(`/connexion?next=${encodeURIComponent(pathname)}`);
  }, [user, router, pathname]);

  const isController = !!user && user.roles.includes("controller") && !needsMfaSetup(user);

  useEffect(() => {
    if (!isController) return;
    let cancelled = false;
    api<{ data: ControllerEvent[] }>("/controller/events")
      .then(({ data }) => !cancelled && setEvents(data))
      .catch((e: Error) => !cancelled && setError(e.message));
    return () => {
      cancelled = true;
    };
  }, [isController]);

  if (user === undefined || user === null) return <div className="h-96 animate-pulse rounded-2xl bg-soft" />;

  if (needsMfaSetup(user)) {
    return (
      <Alert tone="error">
        La double authentification est obligatoire pour contrôler les billets.{" "}
        <Link href="/compte/securite?obligatoire=1" className="font-medium underline">
          L’activer maintenant
        </Link>
      </Alert>
    );
  }
  if (!user.roles.includes("controller")) {
    return <Alert>Cet espace est réservé aux agents de contrôle affectés par un organisateur.</Alert>;
  }
  if (error) return <Alert tone="error">{error}</Alert>;
  if (events === undefined) return <div className="h-64 animate-pulse rounded-2xl bg-soft" />;

  if (selected) {
    return <Scanning event={selected} gate={gate.trim() || selected.gate || "Principale"} onLeave={() => setSelected(null)} />;
  }

  if (events.length === 0) {
    return <Alert>Vous n’êtes affecté à aucun événement à venir. L’organisateur doit vous ajouter à son équipe de contrôle.</Alert>;
  }

  return (
    <div className="flex flex-col gap-4">
      <p className="text-muted">Choisissez l’événement et la porte que vous contrôlez.</p>
      <ul className="flex flex-col gap-3">
        {events.map((event) => (
          <li key={event.uuid} className="flex flex-wrap items-center gap-3 rounded-2xl border border-line p-4">
            <div className="flex min-w-0 flex-col">
              <span className="font-semibold">{event.title}</span>
              <span className="text-sm text-muted first-letter:uppercase">
                {formatDateTime(event.starts_at)}
                {event.venue ? ` · ${event.venue.name}` : ""}
              </span>
              <span className="text-xs text-muted">
                {event.scan_open
                  ? `Contrôle ouvert jusqu’à ${formatTime(event.scan_closes_at)} · ${event.entries} / ${event.expected} entrées`
                  : `Contrôle ouvert à partir du ${formatDateTime(event.scan_opens_at)}`}
              </span>
            </div>
            <button
              type="button"
              className={`${buttonPrimary} ml-auto`}
              disabled={!event.scan_open}
              onClick={() => {
                setGate(event.gate ?? "");
                setSelected(event);
              }}
            >
              Contrôler
            </button>
          </li>
        ))}
      </ul>
    </div>
  );
}

function Scanning({ event, gate, onLeave }: { event: ControllerEvent; gate: string; onLeave: () => void }) {
  const [outcome, setOutcome] = useState<Outcome | null>(null);
  const [busy, setBusy] = useState(false);
  const [closed, setClosed] = useState<string | null>(null);
  const [entries, setEntries] = useState(event.entries);
  const [history, setHistory] = useState<ScanHistoryItem[]>([]);
  const [manual, setManual] = useState("");
  const last = useRef<{ code: string; at: number } | null>(null);
  const autoNext = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  const loadHistory = useCallback(
    () =>
      api<{ data: ScanHistoryItem[] }>(`/controller/scans?event=${event.uuid}`)
        .then(({ data }) => setHistory(data.slice(0, 8)))
        .catch(() => undefined),
    [event.uuid],
  );

  useEffect(() => {
    loadHistory();
    return () => clearTimeout(autoNext.current);
  }, [loadHistory]);

  const next = useCallback(() => {
    clearTimeout(autoNext.current);
    setOutcome(null);
  }, []);

  const submit = useCallback(
    async (code: string) => {
      const now = Date.now();
      if (last.current && last.current.code === code && now - last.current.at < SAME_CODE_COOLDOWN_MS) return;
      last.current = { code, at: now };
      setBusy(true);

      let result: Outcome;
      try {
        if (!navigator.onLine) throw new TypeError("offline");
        const { data } = await api<{ data: ScanVerdict }>(`/controller/events/${event.uuid}/scan`, {
          method: "POST",
          body: { token: code, gate },
        });
        result = data;
      } catch (e) {
        if (e instanceof ApiError && e.status === 409) {
          setClosed(e.message);
          setBusy(false);
          return;
        }
        result =
          e instanceof ApiError && e.status === 403
            ? { result: "NOT_ASSIGNED", message: "Vous n’êtes pas (ou plus) affecté à cet événement." }
            : e instanceof ApiError && e.status !== 0 && e.status < 500 && e.status !== 429
              ? { result: "INVALID", message: e.message }
              : { result: "OFFLINE", message: "Pas de réseau ou serveur injoignable : ne laissez pas entrer sans vérification." };
      }

      setOutcome(result);
      setBusy(false);
      navigator.vibrate?.(result.result === "ACCEPTED" ? 80 : [200, 100, 200]);

      if (result.result === "ACCEPTED") {
        setEntries((n) => n + 1);
        autoNext.current = setTimeout(() => setOutcome(null), AUTO_NEXT_MS);
      }
      if (result.result !== "OFFLINE") loadHistory();
    },
    [event.uuid, gate, loadHistory],
  );

  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-center gap-3">
        <div className="flex min-w-0 flex-col">
          <span className="font-semibold">{event.title}</span>
          <span className="text-sm text-muted">
            {gate} · {entries} / {event.expected} entrées
          </span>
        </div>
        <button type="button" className={`${buttonSecondary} ml-auto`} onClick={onLeave}>
          Changer
        </button>
      </header>

      {closed ? <Alert tone="error">{closed}</Alert> : null}

      {outcome ? <VerdictScreen outcome={outcome} onNext={next} /> : null}
      <div className={outcome ? "hidden" : undefined}>
        <QrScanner onDecode={submit} paused={busy || outcome !== null || closed !== null} />
        {busy ? <p className="mt-2 text-center text-sm text-muted">Vérification…</p> : null}
      </div>

      <details className="rounded-xl border border-line p-3">
        <summary className="cursor-pointer text-sm font-medium">Saisie manuelle du code</summary>
        <form
          className="mt-3 flex flex-col gap-2"
          onSubmit={(e) => {
            e.preventDefault();
            if (manual.trim()) {
              last.current = null;
              void submit(manual.trim());
              setManual("");
            }
          }}
        >
          <label htmlFor="manual-code" className={labelClass}>
            Contenu du QR Code (commence par EVS1.)
          </label>
          <textarea
            id="manual-code"
            className={`${inputClass} h-20 font-mono text-xs`}
            value={manual}
            onChange={(e) => setManual(e.target.value)}
            autoComplete="off"
            spellCheck={false}
          />
          <button type="submit" className={buttonPrimary} disabled={busy || !manual.trim()}>
            Vérifier
          </button>
        </form>
      </details>

      {history.length > 0 ? (
        <section aria-labelledby="historique" className="flex flex-col gap-2">
          <h2 id="historique" className="text-sm font-semibold text-muted">
            Derniers scans
          </h2>
          <ul className="divide-y divide-line rounded-xl border border-line text-sm">
            {history.map((scan) => (
              <li key={scan.uuid} className="flex items-center gap-3 px-3 py-2">
                <span className="w-12 tabular-nums text-muted">{formatTime(scan.scanned_at)}</span>
                <span className="min-w-0 flex-1 truncate">{scan.ticket?.attendee_name ?? "—"}</span>
                <span className={scan.result === "ACCEPTED" ? "font-medium text-brand" : "font-medium text-danger"}>
                  {historyLabel[scan.result]}
                </span>
              </li>
            ))}
          </ul>
        </section>
      ) : null}
    </div>
  );
}
