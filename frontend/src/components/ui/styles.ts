/** Classes partagées : un seul endroit pour l'apparence des boutons et champs. */

const base =
  "inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition-colors " +
  "focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand " +
  "disabled:cursor-not-allowed disabled:opacity-60";

export const buttonPrimary = `${base} on-brand bg-brand hover:bg-brand-hover`;

export const buttonSecondary = `${base} border border-line bg-background text-foreground hover:bg-soft`;

export const buttonGhost = `${base} text-foreground hover:bg-soft`;

export const inputClass =
  "w-full rounded-lg border border-line bg-background px-3 py-2 text-sm text-foreground " +
  "placeholder:text-muted focus:border-brand focus:outline-2 focus:outline-brand/30 " +
  "aria-invalid:border-danger";

export const labelClass = "text-sm font-medium text-foreground";
