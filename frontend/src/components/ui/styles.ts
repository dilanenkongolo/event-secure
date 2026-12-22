/** Classes partagées : un seul endroit pour l'apparence des boutons et champs. */

const base =
  "inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition-colors " +
  "focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand " +
  "disabled:cursor-not-allowed disabled:opacity-60";

export const buttonPrimary = `${base} on-brand bg-brand hover:bg-brand-hover`;

export const buttonSecondary = `${base} border border-line bg-background text-foreground hover:bg-soft`;

export const buttonGhost = `${base} text-foreground hover:bg-soft`;

/** Bouton marine, pour une action importante qui n'est pas l'action principale. */
export const buttonNavy = `${base} bg-navy text-white hover:bg-navy-soft`;

/**
 * « Créer mon événement » : vert franc sur les bandeaux marine, dans les deux thèmes,
 * avec un halo pour qu'il ressorte de l'en-tête.
 */
export const createEventCta =
  "inline-flex items-center justify-center gap-2 rounded-lg bg-[#0e7c55] px-4 py-2.5 text-sm font-bold text-white " +
  "shadow-[0_0_0_3px_rgba(74,222,128,0.25)] transition-colors hover:bg-[#0a5f41] " +
  "focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white";

export const inputClass =
  "w-full rounded-lg border border-line bg-background px-3 py-2 text-sm text-foreground " +
  "placeholder:text-muted focus:border-brand focus:outline-2 focus:outline-brand/30 " +
  "aria-invalid:border-danger";

export const labelClass = "text-sm font-medium text-foreground";
