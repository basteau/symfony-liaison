<script setup lang="ts">
import type { HttpExceptionResponse } from "@inertiajs/core";
import { onMounted, ref } from "vue";

import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import { Form } from "#liaison/inertia";
import type { Props } from "#liaison/pages/Projects/Show";
import { trans } from "#liaison/translations";

import Field from "./Field.vue";

const { project } = defineProps<{ project: Props["project"] }>();
const { fields } = Projects.rename;
const target = Projects.rename({ id: project.id });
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
    v-slot="{ errors, processing }"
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
    <Field
      :of="fields.name"
      :label="trans('ui.project.name')"
      :initial="project.name"
    />
    <Field
      :of="fields.cover"
      :label="trans('ui.cover')"
      :hint="trans('ui.cover_hint')"
    />
    <button type="submit" :disabled="!hydrated || processing">
      {{ processing ? trans("ui.saving") : trans("ui.save") }}
    </button>
  </Form>
</template>
