<script setup lang="ts">
import { onMounted, ref } from "vue";

import { useForm, useRouter } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import type { Props } from "#liaison/pages/Projects/Show";
import { useTranslator } from "#liaison/translations";

const { project } = defineProps<{ project: Props["project"] }>();
const { route } = useRouter();
const { trans } = useTranslator();
const target = route(Projects.rename, { id: project.id });
const form = useForm(target, { name: project.name });
const hydrated = ref(false);

onMounted(() => {
  hydrated.value = true;
});
</script>

<template>
  <form
    class="fields"
    :action="target.url"
    :method="target.method"
    enctype="multipart/form-data"
    @reset.prevent="form.reset()"
    :aria-busy="form.processing"
    @submit.prevent="form.submit()"
  >
    <p v-if="form.failure" role="alert">
      {{
        form.failure.category === "http" &&
        form.failure.status === 403 &&
        form.failure.headers.get("x-project-denial") === "permission"
          ? trans("ui.rename_denied")
          : trans("ui.save_failed")
      }}
    </p>
    <p v-else-if="form.errors._form" role="alert">{{ form.errors._form }}</p>
    <label for="name">{{ trans("ui.project.name") }}</label>
    <input
      id="name"
      v-model="form.fields.name"
      type="text"
      :disabled="!hydrated"
      :readonly="form.processing"
      :aria-invalid="!!form.errors.name"
      aria-describedby="name-error"
      @input="form.clearErrors('name')"
    />
    <p id="name-error" role="alert">{{ form.errors.name }}</p>
    <label for="cover">{{ trans("ui.cover") }}</label>
    <input
      id="cover"
      v-bind="form.file('cover')"
      accept="image/*"
      :disabled="!hydrated || form.processing"
      :aria-invalid="!!form.errors.cover"
      aria-describedby="cover-hint cover-error"
      @input="form.clearErrors('cover')"
    />
    <p id="cover-hint" class="hint">{{ trans("ui.cover_hint") }}</p>
    <p id="cover-error" role="alert">{{ form.errors.cover }}</p>
    <button type="submit" :disabled="!hydrated || form.processing">
      {{ form.processing ? trans("ui.saving") : trans("ui.save") }}
    </button>
  </form>
</template>
