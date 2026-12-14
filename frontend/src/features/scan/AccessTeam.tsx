"use client";

import { useCallback, useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary, buttonSecondary } from "@/components/ui/styles";
import { ApiError, api } from "@/lib/api-client";
import type { AccessStats, ControllerAssignment } from "@/types/api";

/**
 * Organisateur : équipe de contrôle d'un événement (affectation par e-mail) et suivi des entrées.
 */
export function AccessTeam({ eventUuid }: { eventUuid: string }) {
  const [team, setTeam] = useState<ControllerAssignment[] | undefined>();
  const [stats, setStats] = useState<AccessStats | null>(null);
  const [email, setEmail] = useState("");
  const [gate, setGate] = useState("");
  const [error, setError] = useState<ApiError | null>(null);
  const [busy, setBusy] = useState(false);
  const url = `/organizer/events/${eventUuid}/controllers`;

  const load = useCallback(
    () =>
      api<{ data: ControllerAssignment[]; meta: AccessStats }>(url)
        .then(({ data, meta }) => {
          setTeam(data);
          setStats(meta);
        })
        .catch((e) => setError(e instanceof ApiError ? e : new ApiError(0, "Chargement impossible."))),
    [url],
  );

  useEffect(() => {
    load();
  }, [load]);

  async function add(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await api(url, { method: "POST", body: { email: email.trim(), gate: gate.trim() || null } });
      setEmail("");
      setGate("");
      await load();
    } catch (err) {
      setError(err instanceof ApiError ? err : new ApiError(0, "Ajout impossible."));
    } finally {
      setBusy(false);
    }
  }

  async function remove(agentUuid: string) {
    if (!window.confirm("Retirer cet agent du contrôle de l’événement ?")) return;
    await api(`${url}/${agentUuid}`, { method: "DELETE" }).catch(() => undefined);
    await load();
  }

  if (team === undefined) {
    return error ? <Alert tone="error">{error.message}</Alert> : <div className="h-64 animate-pulse rounded-2xl bg-soft" />;
  }

  const used = stats?.tickets.used ?? 0;
  const expected = used + (stats?.tickets.valid ?? 0);
  const refused = stats
    ? stats.scans.ALREADY_USED + stats.scans.INVALID + stats.scans.WRONG_EVENT + stats.scans.CANCELLED
    : 0;

  return (
    <div className="flex flex-col gap-8">
      <section aria-labelledby="entrees" className="grid gap-3 sm:grid-cols-3">
        <h2 id="entrees" className="sr-only">
          Entrées
        </h2>
        <Stat label="Entrées" value={`${used} / ${expected}`} />
        <Stat label="Scans refusés" value={String(refused)} />
        <Stat label="Billets non reconnus" value={String(stats?.scans.INVALID ?? 0)} danger={(stats?.scans.INVALID ?? 0) > 0} />
      </section>

      <section aria-labelledby="equipe" className="flex flex-col gap-3">
        <h2 id="equipe" className="text-lg font-semibold">
          Équipe de contrôle
        </h2>
        {team.length === 0 ? (
          <p className="text-sm text-muted">Aucun agent affecté pour l’instant.</p>
        ) : (
          <ul className="divide-y divide-line rounded-2xl border border-line">
            {team.map((member) => (
              <li key={member.agent.uuid} className="flex flex-wrap items-center gap-3 p-4">
                <div className="flex min-w-0 flex-col">
                  <span className="font-medium">{member.agent.name}</span>
                  <span className="text-xs text-muted">
                    {member.agent.email} · {member.gate ?? "porte libre"} · {member.entries} entrée(s)
                  </span>
                </div>
                <button type="button" className={`${buttonSecondary} ml-auto`} onClick={() => remove(member.agent.uuid)}>
                  Retirer
                </button>
              </li>
            ))}
          </ul>
        )}

        <form onSubmit={add} className="grid gap-3 rounded-2xl bg-soft p-4 sm:grid-cols-[1fr_12rem_auto] sm:items-end">
          <Field
            label="E-mail de l’agent"
            type="email"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            error={error?.field("email")}
            hint="Le compte doit avoir le rôle « agent de contrôle »."
          />
          <Field label="Porte" value={gate} maxLength={50} placeholder="Porte A" onChange={(e) => setGate(e.target.value)} />
          <button type="submit" className={buttonPrimary} disabled={busy}>
            {busy ? "Ajout…" : "Affecter"}
          </button>
        </form>
        {error && !error.field("email") ? <Alert tone="error">{error.message}</Alert> : null}
      </section>
    </div>
  );
}

function Stat({ label, value, danger = false }: { label: string; value: string; danger?: boolean }) {
  return (
    <div className="flex flex-col gap-1 rounded-2xl border border-line p-4">
      <span className="text-sm text-muted">{label}</span>
      <span className={`text-2xl font-semibold tabular-nums ${danger ? "text-danger" : ""}`}>{value}</span>
    </div>
  );
}
