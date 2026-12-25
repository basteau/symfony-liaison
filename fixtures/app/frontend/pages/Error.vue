<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { computed } from "vue";

import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import { trans } from "#liaison/translations";

const { status } = defineProps<{ status: number }>();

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
    <Link :href="Projects.index()">{{ trans("ui.projects") }} →</Link>
  </section>
</template>
