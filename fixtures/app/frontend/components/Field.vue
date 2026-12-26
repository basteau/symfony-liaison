<script setup lang="ts">
import { useFormContext } from "@inertiajs/vue3";
import { computed, useId } from "vue";

import type { FieldAttributes } from "#liaison";

defineOptions({ inheritAttrs: false });

const { of, hint } = defineProps<{
  of: FieldAttributes;
  label: string;
  hint?: string;
  initial?: string | number | null;
}>();

const id = useId();
const form = useFormContext<Record<string, string>>();

// A list control is named tags[], but its error has the key tags.
const key = computed(() => of.name.replace("[]", ""));

// Symfony checks the field when the visitor leaves it after a change. Files are only sent on submit.
const validate = () => {
  if (of.type !== "file") {
    form?.validate(key.value);
  }
};
</script>

<template>
  <div class="field">
    <label :for="id">{{ label }}</label>
    <!-- .attr sets the initial value without overwriting an edit when the form renders again. -->
    <input
      v-bind="{ type: 'text', ...$attrs, ...of }"
      :id="id"
      :value.attr="initial"
      :aria-invalid="!!form?.errors[key]"
      :aria-describedby="hint ? `${id}-hint ${id}-error` : `${id}-error`"
      @input="form?.clearErrors(key)"
      @change="validate"
    />
    <p v-if="hint" :id="`${id}-hint`" class="hint">{{ hint }}</p>
    <p :id="`${id}-error`" role="alert">{{ form?.errors[key] }}</p>
  </div>
</template>
