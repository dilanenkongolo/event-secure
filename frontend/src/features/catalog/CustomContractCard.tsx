"use client";

import { useEffect, useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { Field } from "@/components/ui/Field";
import { buttonPrimary } from "@/components/ui/styles";
import { ApiError, api } from "@/lib/api-client";

const TOPICS = [
  { value: "CUSTOM_CONTRACT", label: "Contrat sur mesure" },
  { value: "HIGH_VOLUME", label: "Grand événement (gros volume)" },
  { value: "SPONSORSHIP", label: "Partenariat ou sponsoring" },
  { value: "OTHER", label: "Autre demande" },
];

const WHATSAPP_TEXT = "Bonjour EVENT SECURE, je souhaite discuter d’un contrat sur mesure pour mon événement.";

const empty = { topic: "CUSTOM_CONTRACT", company: "", phone: "", expected_tickets: "", message: "" };

function WhatsAppIcon() {
  return (
    <svg aria-hidden viewBox="0 0 24 24" className="size-5" fill="currentColor">
      <path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.5 0-3-.4-4.3-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.4.1-.6.3-.2.2-.8.8-.8 2s.8 2.3.9 2.5c.1.2 1.6 2.5 4 3.5 1.5.6 2 .7 2.8.6.4-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3z" />
    </svg>
  );
}

/**
 * Carte « Contrat sur mesure » : contact WhatsApp direct et formulaire pour les demandes spéciales
 * (enregistrées côté serveur et transmises aux administrateurs).
 */
export function CustomContractCard() {
  const [whatsapp, setWhatsapp] = useState<string | null>(null);
  const [form, setForm] = useState(empty);
  const [error, setError] = useState<ApiError | null>(null);
  const [sent, setSent] = useState(false);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api<{ data: { whatsapp: string | null } }>("/contact/info")
      .then(({ data }) => setWhatsapp(data.whatsapp && /^\d{8,15}$/.test(data.whatsapp) ? data.whatsapp : null))
      .catch(() => setWhatsapp(null));
  }, []);

  const set = (name: keyof typeof empty) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>) =>
    setForm((f) => ({ ...f, [name]: e.target.value }));

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await api("/contact-requests", {
        method: "POST",
        body: {
          topic: form.topic,
          company: form.company.trim() || null,
          phone: form.phone.trim() || null,
          expected_tickets: form.expected_tickets ? Number(form.expected_tickets) : null,
          message: form.message.trim(),
        },
      });
      setForm(empty);
      setSent(true);
    } catch (err) {
      setError(err instanceof ApiError ? err : new ApiError(0, "Envoi impossible. Réessayez."));
    } finally {
      setBusy(false);
    }
  }

  const general = error && Object.keys(error.errors).length === 0 ? error.message : null;

  return (
    <section aria-labelledby="contrat-sur-mesure" className="mt-12 overflow-hidden rounded-xl border-2 border-brand">
      <div className="flex flex-wrap items-center justify-between gap-4 bg-navy p-6 text-white">
        <div className="max-w-xl">
          <h2 id="contrat-sur-mesure" className="text-2xl font-bold">
            Contrat sur mesure
          </h2>
          <p className="mt-1 text-sm text-slate-300">
            Festival sur plusieurs jours, gros volume, partenariat, autre type de contrat ? Contactez-nous : nous
            construisons une formule adaptée à votre événement.
          </p>
        </div>
        {whatsapp ? (
          <a
            href={`https://wa.me/${whatsapp}?text=${encodeURIComponent(WHATSAPP_TEXT)}`}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-2 rounded-lg bg-[#25D366] px-5 py-3 font-semibold text-[#0b2e1a] hover:bg-[#1ebe5a] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
          >
            <WhatsAppIcon />
            Écrire sur WhatsApp
          </a>
        ) : null}
      </div>

      <form onSubmit={submit} className="flex flex-col gap-4 p-6" noValidate>
        <h3 className="font-semibold">Demande spéciale</h3>
        {sent ? (
          <Alert tone="success">Demande envoyée. Notre équipe vous répond sous 48 h par e-mail ou par téléphone.</Alert>
        ) : null}
        {general ? <Alert tone="error">{general}</Alert> : null}

        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Objet" required error={error?.field("topic")}>
            {(control) => (
              <select {...control} value={form.topic} onChange={set("topic")}>
                {TOPICS.map((t) => (
                  <option key={t.value} value={t.value}>
                    {t.label}
                  </option>
                ))}
              </select>
            )}
          </Field>
          <Field label="Structure" value={form.company} onChange={set("company")} maxLength={150} error={error?.field("company")} />
          <Field
            label="Téléphone"
            type="tel"
            autoComplete="tel"
            placeholder="+243 81 234 5678"
            value={form.phone}
            onChange={set("phone")}
            error={error?.field("phone")}
          />
          <Field
            label="Billets prévus"
            type="number"
            min={1}
            value={form.expected_tickets}
            onChange={set("expected_tickets")}
            error={error?.field("expected_tickets")}
          />
        </div>
        <Field label="Votre besoin" required error={error?.field("message")} hint="20 à 2 000 caractères.">
          {(control) => (
            <textarea {...control} rows={5} maxLength={2000} value={form.message} onChange={set("message")} />
          )}
        </Field>
        <button type="submit" className={`${buttonPrimary} self-start`} disabled={busy}>
          {busy ? "Envoi…" : "Envoyer ma demande"}
        </button>
      </form>
    </section>
  );
}
