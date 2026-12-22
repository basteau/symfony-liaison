<script setup lang="ts">
import { Deferred, Head, Link, router } from "@inertiajs/vue3";

import { useRouter, useTranslator, useForm } from "#liaison";
import * as Projects from "#liaison/Controller/Projects/ProjectsController";
import type { ActivityList } from "#liaison/Dto/Frontend/ActivityList";
import type { ProjectView } from "#liaison/Dto/Frontend/ProjectView";

const { project, activity } = defineProps<{
  project: ProjectView;
  activity?: ActivityList;
}>();

const { path } = useRouter();
const { trans } = useTranslator();
const form = useForm(Projects.rename, { name: project.name });

// This form reports failed visits inline, so skip the layout's global notice.
const save = () =>
  form.submit(
    { id: project.id },
    { onHttpException: () => false, onNetworkError: () => false }
  );
</script>

<template>
  <Head :title="project.name" />
  <Link :href="path(Projects.index)" class="back"
    >← {{ trans("ui.projects") }}</Link
  >
  <header>
    <h1 aria-live="polite">{{ project.name }}</h1>
    <span class="number">#{{ project.id }}</span>
  </header>
  <section>
    <form :aria-busy="form.processing" @submit.prevent="save">
      <p v-if="form.failure" role="alert">{{ trans("ui.save_failed") }}</p>
      <p v-else-if="form.errors._form" role="alert">{{ form.errors._form }}</p>
      <label for="name">{{ trans("ui.project.name") }}</label>
      <div class="row">
        <input
          id="name"
          v-model="form.name"
          type="text"
          :readonly="form.processing"
          :aria-invalid="!!form.errors.name"
          aria-describedby="name-error"
          @input="form.clearErrors('name')"
        />
        <button type="submit" :disabled="form.processing">
          {{ form.processing ? trans("ui.saving") : trans("ui.save") }}
        </button>
      </div>
      <p id="name-error" role="alert">{{ form.errors.name }}</p>
    </form>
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
