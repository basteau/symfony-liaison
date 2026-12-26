<script lang="ts">
  import { useFormContext } from "@inertiajs/svelte";
  import type { HTMLInputAttributes } from "svelte/elements";

  import type { FieldAttributes } from "#liaison";

  type Props = Omit<HTMLInputAttributes, "form"> & {
    of: FieldAttributes;
    label: string;
    hint?: string;
  };

  const { of, label, hint, ...input }: Props = $props();
  const id = $props.id();
  const form = useFormContext<Record<string, string>>();

  // A list control is named tags[], but its error has the key tags.
  const key = $derived(of.name.replace("[]", ""));

  // Symfony checks the field when the visitor leaves it after a change. Files are only sent on submit.
  const validate = () => {
    if (of.type !== "file") {
      form?.validate(key);
    }
  };
</script>

<div class="field">
  <label for={id}>{label}</label>
  <input
    type="text"
    {...input}
    {...of}
    {id}
    aria-invalid={!!form?.errors[key]}
    aria-describedby={hint ? `${id}-hint ${id}-error` : `${id}-error`}
    oninput={() => form?.clearErrors(key)}
    onchange={validate}
  />
  {#if hint}<p id={`${id}-hint`} class="hint">{hint}</p>{/if}
  <p id={`${id}-error`} role="alert">{form?.errors[key]}</p>
</div>
