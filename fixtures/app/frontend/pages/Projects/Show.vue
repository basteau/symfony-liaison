<script setup lang="ts">
import { Deferred, Head, Link, router } from "@inertiajs/vue3";

import { useRouter } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import type { Props } from "#liaison/pages/Projects/Show";
import { useTranslator } from "#liaison/translations";

import ProjectEditor from "../../components/ProjectEditor.vue";

const { project, cover, activity } = defineProps<Props>();
const { route } = useRouter();
const { trans } = useTranslator();
</script>

<template>
  <Head :title="project.name" />
  <Link :href="route(Projects.index)" class="back"
    >← {{ trans("ui.projects") }}</Link
  >
  <header>
    <h1 aria-live="polite">{{ project.name }}</h1>
    <span class="number">#{{ project.id }}</span>
  </header>
  <img v-if="cover" :src="cover" alt="" class="cover" />
  <section>
    <ProjectEditor :key="project.id" :project="project" />
  </section>
  <section>
    <h2>{{ trans("ui.activity") }}</h2>
    <Deferred data="activity">
      <template #fallback
        ><p role="status">{{ trans("ui.loading") }}</p></template
      >
      <template #rescue="{ reloading }">
        <p role="alert">{{ trans("ui.activity_failed") }}</p>
        <button
          type="button"
          :disabled="reloading"
          @click="router.reload({ only: ['activity'] })"
        >
          {{ trans("ui.try_again") }}
        </button>
      </template>
      <ul>
        <li v-for="item in activity?.items" :key="item">{{ item }}</li>
      </ul>
    </Deferred>
  </section>
</template>
