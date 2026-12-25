<script setup lang="ts">
import type { HttpExceptionResponse } from "@inertiajs/core";
import { Form } from "@inertiajs/vue3";
import { onMounted, ref } from "vue";

import { useRoutes } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import type { Props } from "#liaison/pages/Projects/Show";
import { useTranslator } from "#liaison/translations";

const { project } = defineProps<{ project: Props["project"] }>();
const { route } = useRoutes();
const { trans } = useTranslator();
const target = route(Projects.rename, { id: project.id });
const failure = ref("");

const failed = (response?: HttpExceptionResponse) => {
  failure.value =
    response?.status === 403 &&
    response.headers["x-project-denial"] === "permission"
      ? trans("ui.rename_denied")
      : trans("ui.save_failed");

  return false;
};

const hydrated = ref(false);

onMounted(() => {
  hydrated.value = true;
});
</script>

<template>
  <Form
    v-slot="{ errors, processing, clearErrors }"
    class="fields"
    :action="target"
    :reset-on-success="['cover']"
    set-defaults-on-success
    disable-while-processing
    :options="{ preserveScroll: true }"
    @start="failure = ''"
    @http-exception="failed"
    @network-error="() => failed()"
  >
    <p v-if="failure || errors._form" role="alert">
      {{ failure || errors._form }}
    </p>
    <label for="name">{{ trans("ui.project.name") }}</label>
    <input
      id="name"
      name="name"
      :value.attr="project.name"
      type="text"
      :disabled="!hydrated"
      :aria-invalid="!!errors.name"
      aria-describedby="name-error"
      @input="clearErrors('name')"
    />
    <p id="name-error" role="alert">{{ errors.name }}</p>
    <label for="cover">{{ trans("ui.cover") }}</label>
    <input
      id="cover"
      type="file"
      name="cover"
      accept="image/*"
      :disabled="!hydrated"
      :aria-invalid="!!errors.cover"
      aria-describedby="cover-hint cover-error"
      @input="clearErrors('cover')"
    />
    <p id="cover-hint" class="hint">{{ trans("ui.cover_hint") }}</p>
    <p id="cover-error" role="alert">{{ errors.cover }}</p>
    <button type="submit" :disabled="!hydrated || processing">
      {{ processing ? trans("ui.saving") : trans("ui.save") }}
    </button>
  </Form>
</template>
