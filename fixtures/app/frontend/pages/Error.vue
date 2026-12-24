<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { computed } from "vue";

import { useAction, useTranslator } from "#liaison";
import index from "#liaison/App/Controller/Projects/ProjectsController/index";

const { status } = defineProps<{ status: number }>();

const projects = useAction(index);
const { trans } = useTranslator();

const message = computed(() => {
  if (status === 403) {
    return trans("ui.error.forbidden");
  }

  return status === 404
    ? trans("ui.error.not_found")
    : trans("ui.error.server");
});
</script>

<template>
  <Head :title="message" />
  <p class="number">{{ status }}</p>
  <h1>{{ message }}</h1>
  <section>
    <Link :href="projects()">{{ trans("ui.projects") }} →</Link>
  </section>
</template>
