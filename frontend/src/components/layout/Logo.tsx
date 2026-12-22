/** Bouclier vert à coche : le symbole de la marque. */
export function LogoMark({ className = "size-8" }: { className?: string }) {
  return (
    <svg aria-hidden viewBox="0 0 24 24" className={className}>
      <path d="M12 2l8 3v6c0 5-3.4 9.3-8 11-4.6-1.7-8-6-8-11V5l8-3z" fill="#0e7c55" />
      <path
        d="M8 12l3 3 5-6"
        fill="none"
        stroke="#fff"
        strokeWidth={2.2}
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

/** Symbole et nom, pour les fonds marine. */
export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2.5 text-white">
      <LogoMark />
      <span className={`font-heading text-lg font-bold tracking-wide ${compact ? "hidden sm:inline" : ""}`}>
        EVENT SECURE
      </span>
    </span>
  );
}
