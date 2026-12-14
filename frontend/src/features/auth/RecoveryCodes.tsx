"use client";

import { useState } from "react";
import { Alert } from "@/components/ui/Alert";
import { buttonPrimary, buttonSecondary } from "@/components/ui/styles";

type RecoveryCodesProps = {
  codes: string[];
  onDone: () => void;
};

/** Affichage unique des codes de récupération : le serveur n'en garde que l'empreinte. */
export function RecoveryCodes({ codes, onDone }: RecoveryCodesProps) {
  const [copied, setCopied] = useState(false);
  const [saved, setSaved] = useState(false);

  const text = `EVENT SECURE – codes de récupération\nChaque code ne fonctionne qu'une fois.\n\n${codes.join("\n")}\n`;

  async function copy() {
    try {
      await navigator.clipboard.writeText(text);
      setCopied(true);
    } catch {
      setCopied(false);
    }
  }

  function download() {
    const url = URL.createObjectURL(new Blob([text], { type: "text/plain;charset=utf-8" }));
    const link = document.createElement("a");
    link.href = url;
    link.download = "event-secure-codes-recuperation.txt";
    link.click();
    URL.revokeObjectURL(url);
  }

  return (
    <div className="flex flex-col gap-4">
      <Alert tone="info">
        Conservez ces codes hors de votre téléphone (papier, gestionnaire de mots de passe). Ils permettent de vous
        connecter si vous perdez votre téléphone. <strong>Ils ne seront plus affichés.</strong>
      </Alert>
      <ol className="grid grid-cols-2 gap-2 rounded-xl border border-line bg-soft p-4 font-mono text-sm sm:text-base">
        {codes.map((code) => (
          <li key={code} className="select-all">
            {code}
          </li>
        ))}
      </ol>
      <div className="flex flex-wrap gap-2">
        <button type="button" onClick={copy} className={buttonSecondary}>
          {copied ? "Copié ✓" : "Copier"}
        </button>
        <button type="button" onClick={download} className={buttonSecondary}>
          Télécharger (.txt)
        </button>
      </div>
      <label className="flex items-center gap-2 text-sm">
        <input type="checkbox" checked={saved} onChange={(e) => setSaved(e.target.checked)} className="size-4 accent-brand" />
        J&apos;ai conservé mes codes de récupération en lieu sûr
      </label>
      <button type="button" onClick={onDone} disabled={!saved} className={`${buttonPrimary} self-start`}>
        Terminer
      </button>
    </div>
  );
}
