/** Coordonnées publiques du projet (GET /contact/info), configurées côté serveur. */
export type ContactInfo = {
  /** Numéro au format international sans « + », pour wa.me. */
  whatsapp: string | null;
  /** Numéro affiché : « 0971 428 243 ». */
  phone_display: string | null;
  email: string | null;
};

export const CUSTOM_OFFER_TEXT = "Bonjour EVENT SECURE, je souhaite une offre personnalisée pour mon événement.";

export function whatsappLink(number: string, text: string = CUSTOM_OFFER_TEXT): string {
  return `https://wa.me/${number}?text=${encodeURIComponent(text)}`;
}

export function mailLink(email: string): string {
  return `mailto:${email}?subject=${encodeURIComponent("Offre personnalisée EVENT SECURE")}`;
}

/** Numéro et adresse validés avant d'être placés dans un lien. */
export function sanitizeContact(info: Partial<ContactInfo> | null | undefined): ContactInfo {
  const whatsapp = info?.whatsapp && /^\d{8,15}$/.test(info.whatsapp) ? info.whatsapp : null;
  const email = info?.email && /^[^\s@<>"]+@[^\s@<>"]+\.[^\s@<>"]+$/.test(info.email) ? info.email : null;
  return { whatsapp, phone_display: whatsapp ? (info?.phone_display ?? null) : null, email };
}

export function WhatsAppIcon({ className = "size-5" }: { className?: string }) {
  return (
    <svg aria-hidden viewBox="0 0 24 24" className={className} fill="currentColor">
      <path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.5 0-3-.4-4.3-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.4.1-.6.3-.2.2-.8.8-.8 2s.8 2.3.9 2.5c.1.2 1.6 2.5 4 3.5 1.5.6 2 .7 2.8.6.4-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3z" />
    </svg>
  );
}

export function MailIcon({ className = "size-5" }: { className?: string }) {
  return (
    <svg aria-hidden viewBox="0 0 24 24" className={className} fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
      <path d="M3 6h18v12H3zM3 7l9 6 9-6" />
    </svg>
  );
}

/** Vert WhatsApp foncé : contraste suffisant avec le texte blanc. */
export const whatsappButton =
  "inline-flex items-center justify-center gap-2 rounded-lg bg-[#128c4a] px-4 py-2.5 text-sm font-semibold text-white " +
  "hover:bg-[#0e7038] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#128c4a]";
