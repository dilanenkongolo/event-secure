"use client";

import { useEffect, useState } from "react";
import { MailIcon, WhatsAppIcon, mailLink, sanitizeContact, whatsappLink, type ContactInfo } from "@/features/contact/contact";
import { api } from "@/lib/api-client";

/**
 * Boutons de contact flottants, sur toutes les pages : WhatsApp et e-mail du projet.
 * Absents tant qu'aucune coordonnée n'est configurée côté serveur.
 */
export function ContactFloat() {
  const [info, setInfo] = useState<ContactInfo | null>(null);

  useEffect(() => {
    api<{ data: ContactInfo }>("/contact/info")
      .then((r) => setInfo(sanitizeContact(r.data)))
      .catch(() => undefined);
  }, []);

  if (!info || (!info.whatsapp && !info.email)) return null;

  return (
    <div className="fixed bottom-5 right-5 z-40 flex flex-col items-end gap-3 print:hidden">
      {info.email ? (
        <a
          href={mailLink(info.email)}
          aria-label={`Écrire un e-mail à ${info.email}`}
          title={info.email}
          className="flex size-12 items-center justify-center rounded-full border border-line bg-background text-foreground shadow-lg hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        >
          <MailIcon />
        </a>
      ) : null}
      {info.whatsapp ? (
        <a
          href={whatsappLink(info.whatsapp)}
          target="_blank"
          rel="noopener noreferrer"
          aria-label={`Nous contacter sur WhatsApp${info.phone_display ? ` au ${info.phone_display}` : ""}`}
          title={info.phone_display ? `WhatsApp ${info.phone_display}` : "WhatsApp"}
          className="flex size-14 items-center justify-center rounded-full bg-[#128c4a] text-white shadow-lg hover:bg-[#0e7038] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#128c4a]"
        >
          <WhatsAppIcon className="size-7" />
        </a>
      ) : null}
    </div>
  );
}
