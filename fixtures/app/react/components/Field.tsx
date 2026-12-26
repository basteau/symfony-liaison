import { useFormContext } from "@inertiajs/react";
import { useId } from "react";
import type { ComponentProps } from "react";

import type { FieldAttributes } from "#liaison";

type Props = ComponentProps<"input"> & {
  of: FieldAttributes;
  label: string;
  hint?: string;
};

export default function Field({ of, label, hint, ...input }: Props) {
  const id = useId();
  const form = useFormContext<Record<string, string>>();
  // A list control is named tags[], but its error has the key tags.
  const key = of.name.replace("[]", "");

  // Symfony checks the field when the visitor leaves it after a change. Files are only sent on submit.
  const validate = () => {
    if (of.type !== "file") {
      form?.validate(key);
    }
  };

  return (
    <div className="field">
      <label htmlFor={id}>{label}</label>
      <input
        type="text"
        {...input}
        {...of}
        id={id}
        aria-invalid={!!form?.errors[key]}
        aria-describedby={hint ? `${id}-hint ${id}-error` : `${id}-error`}
        onInput={() => form?.clearErrors(key)}
        onBlur={validate}
      />
      {hint && (
        <p id={`${id}-hint`} className="hint">
          {hint}
        </p>
      )}
      <p id={`${id}-error`} role="alert">
        {form?.errors[key]}
      </p>
    </div>
  );
}
