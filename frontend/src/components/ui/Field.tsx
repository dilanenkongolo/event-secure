import { useId } from "react";
import { inputClass, labelClass } from "@/components/ui/styles";

type FieldProps = {
  label: string;
  error?: string;
  hint?: string;
  children?: (props: { id: string; "aria-invalid": boolean; "aria-describedby"?: string; className: string }) => React.ReactNode;
} & Omit<React.InputHTMLAttributes<HTMLInputElement>, "children">;

/**
 * Champ de formulaire accessible : libellé associé, message d'erreur annoncé
 * (aria-describedby), état invalide visible. `children` permet d'y placer un select ou textarea.
 */
export function Field({ label, error, hint, children, ...inputProps }: FieldProps) {
  const id = useId();
  const describedBy = error ? `${id}-error` : hint ? `${id}-hint` : undefined;
  const control = { id, "aria-invalid": !!error, "aria-describedby": describedBy, className: inputClass };

  return (
    <div className="flex flex-col gap-1.5">
      <label htmlFor={id} className={labelClass}>
        {label}
        {inputProps.required ? <span className="text-danger" aria-hidden> *</span> : null}
      </label>
      {children ? children(control) : <input {...inputProps} {...control} />}
      {error ? (
        <p id={`${id}-error`} className="text-sm text-danger">
          {error}
        </p>
      ) : hint ? (
        <p id={`${id}-hint`} className="text-xs text-muted">
          {hint}
        </p>
      ) : null}
    </div>
  );
}
