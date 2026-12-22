/** Illustration du bandeau d'accueil : un billet nominatif d'exemple (aucune donnée réelle). */

const QR_MODULES =
  "M2 2h3v3H2zM16 2h3v3h-3zM2 16h3v3H2zM8 0h1v2H8zM10 1h2v1h-2zM9 3h2v1H9zM12 3h1v3h-1zM8 5h2v1H8zM10 6h1v2h-1zM0 8h2v1H0zM3 8h3v1H3zM7 8h2v2H7zM12 8h3v1h-3zM16 8h2v2h-2zM19 8h2v1h-2zM1 10h2v2H1zM4 10h1v3H4zM9 10h3v1H9zM13 10h1v2h-1zM15 11h3v1h-3zM19 10h1v3h-1zM6 11h2v1H6zM8 12h1v2H8zM10 12h2v2h-2zM17 13h2v1h-2zM8 15h3v1H8zM12 15h2v2h-2zM15 14h1v3h-1zM17 15h3v1h-3zM9 17h2v2H9zM13 18h3v1h-3zM17 17h1v3h-1zM19 18h2v1h-2zM8 20h4v1H8zM14 20h2v1h-2zM19 20h2v1h-2z";

export function TicketPreview() {
  return (
    <figure className="w-full max-w-sm overflow-hidden rounded-2xl bg-white text-slate-900 shadow-[0_24px_48px_rgba(0,0,0,0.28)]">
      <div className="flex items-start justify-between gap-3 border-b border-dashed border-slate-300 p-5">
        <div>
          <p className="text-xs text-slate-600">Billet nominatif · exemple</p>
          <p className="mt-0.5 font-heading text-lg font-semibold">Nuit du jazz de Kinshasa</p>
          <p className="text-sm text-slate-600">Sam. 20 février · 19 h 00</p>
        </div>
        <span className="rounded-full bg-[#e7f5ee] px-2.5 py-1 text-xs font-semibold text-[#0a5f41]">Valide</span>
      </div>
      <div className="flex items-center gap-5 p-5">
        <svg viewBox="0 0 21 21" className="size-32 shrink-0" shapeRendering="crispEdges" role="img" aria-label="QR code d'exemple">
          <rect width="21" height="21" fill="#fff" />
          <path fill="#0b1f3a" d="M0 0h7v7H0zM14 0h7v7h-7zM0 14h7v7H0z" />
          <path fill="#fff" d="M1 1h5v5H1zM15 1h5v5h-5zM1 15h5v5H1z" />
          <path fill="#0b1f3a" d={QR_MODULES} />
        </svg>
        <dl className="grid gap-2 text-sm">
          <div>
            <dt className="text-xs text-slate-600">Participant</dt>
            <dd className="font-semibold">Grace Mbuyi</dd>
          </div>
          <div>
            <dt className="text-xs text-slate-600">Catégorie</dt>
            <dd className="font-semibold">VIP</dd>
          </div>
          <div>
            <dt className="text-xs text-slate-600">Référence</dt>
            <dd className="font-mono">EVS-7K4Q-9M2X</dd>
          </div>
        </dl>
      </div>
      <figcaption className="flex items-center gap-2 bg-slate-100 px-5 py-3 text-xs text-slate-600">
        <svg aria-hidden viewBox="0 0 24 24" className="size-4 shrink-0" fill="none" stroke="#0e7c55" strokeWidth={2}>
          <path d="M12 2l8 3v6c0 5-3.4 9.3-8 11-4.6-1.7-8-6-8-11V5l8-3z" />
        </svg>
        Présentez ce billet avec votre pièce d&apos;identité
      </figcaption>
    </figure>
  );
}
