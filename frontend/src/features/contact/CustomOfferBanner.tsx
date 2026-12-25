import { MailIcon, WhatsAppIcon, mailLink, sanitizeContact, whatsappButton, whatsappLink } from "@/features/contact/contact";
import { buttonSecondary } from "@/components/ui/styles";
import { fetchPublic } from "@/lib/api-server";
import type { ContactInfo } from "@/features/contact/contact";

/**
 * « Offre personnalisée ? » sous les formules : WhatsApp (numéro affiché) et e-mail du projet.
 * Sans coordonnées configurées, l'encart invite seulement à passer par l'espace organisateur.
 */
export async function CustomOfferBanner() {
  let info: ContactInfo = { whatsapp: null, phone_display: null, email: null };
  try {
    info = sanitizeContact((await fetchPublic<{ data: ContactInfo }>("/contact/info"))?.data);
  } catch {
    // Coordonnées indisponibles : l'encart reste, sans boutons
  }

  return (
    <div className="mt-8 flex flex-wrap items-center justify-between gap-5 rounded-xl border border-line bg-soft p-6">
      <div className="max-w-xl">
        <h3 className="text-lg font-semibold">Offre personnalisée ? Contactez-nous</h3>
        <p className="mt-1 text-sm text-muted">
          Grand volume de billets, plusieurs dates, sponsoring ou besoin particulier : nous construisons une formule sur mesure.
          {info.phone_display ? (
            <>
              {" "}
              WhatsApp : <span className="font-semibold text-foreground">{info.phone_display}</span>
            </>
          ) : null}
          {info.email ? (
            <>
              {" "}
              · E-mail : <span className="font-semibold text-foreground">{info.email}</span>
            </>
          ) : null}
        </p>
      </div>
      <div className="flex flex-wrap gap-3">
        {info.whatsapp ? (
          <a href={whatsappLink(info.whatsapp)} target="_blank" rel="noopener noreferrer" className={whatsappButton}>
            <WhatsAppIcon />
            WhatsApp
          </a>
        ) : null}
        {info.email ? (
          <a href={mailLink(info.email)} className={buttonSecondary}>
            <MailIcon />
            E-mail
          </a>
        ) : null}
      </div>
    </div>
  );
}
