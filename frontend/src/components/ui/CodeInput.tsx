import { inputClass } from "@/components/ui/styles";

type CodeInputProps = {
  id: string;
  name?: string;
  value: string;
  onChange: (value: string) => void;
  invalid?: boolean;
  describedBy?: string;
  autoFocus?: boolean;
};

/**
 * Saisie d'un code TOTP à 6 chiffres : clavier numérique sur mobile,
 * remplissage automatique par le système (autocomplete="one-time-code").
 */
export function CodeInput({ id, name = "code", value, onChange, invalid, describedBy, autoFocus }: CodeInputProps) {
  return (
    <input
      id={id}
      name={name}
      value={value}
      onChange={(e) => onChange(e.target.value.replace(/\D/g, "").slice(0, 6))}
      inputMode="numeric"
      autoComplete="one-time-code"
      pattern="\d{6}"
      maxLength={6}
      placeholder="123456"
      autoFocus={autoFocus}
      aria-invalid={invalid}
      aria-describedby={describedBy}
      className={`${inputClass} text-center font-mono text-2xl tracking-[0.5em]`}
    />
  );
}
