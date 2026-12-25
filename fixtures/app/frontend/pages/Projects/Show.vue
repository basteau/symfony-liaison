<script setup lang="ts">
import { http, HttpResponseError } from "@inertiajs/core";
import { Deferred, Head, Link, router } from "@inertiajs/vue3";
import { onMounted, onUnmounted, ref, useTemplateRef, watch } from "vue";

import { useAction, useTranslator, useForm } from "#liaison";
import index from "#liaison/App/Controller/Projects/ProjectsController/index";
import rename from "#liaison/App/Controller/Projects/ProjectsController/rename";
import type { Props } from "#liaison/pages/Projects/Show";

const { project, cover, activity } = defineProps<Props>();

const projects = useAction(index);
const renameProject = useAction(rename);
const { trans } = useTranslator();

const form = useForm(() => renameProject({ id: project.id }), {
  name: project.name,
  cover: null,
});

const coverInput = useTemplateRef("cover-input");
const denied = ref(false);

let stop: (() => void) | undefined;

onMounted(() => {
  stop = http.onError((failure) => {
    if (
      failure instanceof HttpResponseError &&
      failure.url &&
      new URL(failure.url, document.baseURI).href ===
        renameProject.url({ id: project.id })
    ) {
      denied.value =
        failure.response.headers["x-project-denial"] === "permission";
    }
  });
});

onUnmounted(() => stop?.());

const pickCover = () => {
  form.clearErrors("cover");
  form.cover = coverInput.value?.files?.[0] ?? null;
};

watch(
  () => form.wasSuccessful,
  (saved) => {
    if (saved) {
      form.cover = null;
      form.defaults();

      if (coverInput.value) {
        coverInput.value.value = "";
      }
    }
  }
);
</script>

<template>
  <Head :title="project.name" />
  <Link :href="projects()" class="back">← {{ trans("ui.projects") }}</Link>
  <header>
    <h1 aria-live="polite">{{ project.name }}</h1>
    <span class="number">#{{ project.id }}</span>
  </header>
  <img v-if="cover" :src="cover" alt="" class="cover" />
  <section>
    <form v-bind="form.bind" class="fields" :aria-busy="form.processing">
      <p v-if="form.failure" role="alert">
        {{
          form.failure.status === 403 && denied
            ? trans("ui.rename_denied")
            : trans("ui.save_failed")
        }}
      </p>
      <p v-else-if="form.errors._form" role="alert">{{ form.errors._form }}</p>
      <label for="name">{{ trans("ui.project.name") }}</label>
      <input
        id="name"
        v-model="form.name"
        type="text"
        :readonly="form.processing"
        :aria-invalid="!!form.errors.name"
        aria-describedby="name-error"
        @input="form.clearErrors('name')"
      />
      <p id="name-error" role="alert">{{ form.errors.name }}</p>
      <label for="cover">{{ trans("ui.cover") }}</label>
      <input
        id="cover"
        ref="cover-input"
        type="file"
        accept="image/*"
        :disabled="form.processing"
        :aria-invalid="!!form.errors.cover"
        aria-describedby="cover-hint cover-error"
        @change="pickCover"
      />
      <p id="cover-hint" class="hint">{{ trans("ui.cover_hint") }}</p>
      <p id="cover-error" role="alert">{{ form.errors.cover }}</p>
      <button type="submit" :disabled="form.processing">
        {{ form.processing ? trans("ui.saving") : trans("ui.save") }}
      </button>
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
