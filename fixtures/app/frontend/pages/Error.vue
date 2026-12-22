<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { computed } from "vue";

import { useRouter, useTranslator } from "#liaison";
import * as Projects from "#liaison/Controller/Projects/ProjectsController";

const { status } = defineProps<{ status: number }>();

const { path } = useRouter();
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
    <Link :href="path(Projects.index)">{{ trans("ui.projects") }} →</Link>
  </section>
</template>
