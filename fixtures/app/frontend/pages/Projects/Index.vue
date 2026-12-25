<script setup lang="ts">
import { Head, Link, useProp } from "@inertiajs/vue3";
import { onMounted, ref } from "vue";

import { useForm, usePoll, useRouter } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import type { Props } from "#liaison/pages/Projects/Index";
import { useTranslator } from "#liaison/translations";

import ProjectSearch from "../../components/ProjectSearch.vue";

const { projects, compact: initialCompact } = defineProps<Props>();
const { loading } = useProp("projects");

usePoll<Props>(30_000, { only: ["projects"] });

const { route, absolute } = useRouter();
const { trans } = useTranslator();
const compact = ref(initialCompact);
const saved = ref(false);
const hydrated = ref(false);

onMounted(() => {
  hydrated.value = true;
});

const form = useForm(route(Projects.updatePreferences), {
  compact: initialCompact,
});

const save = async () => {
  saved.value = false;
  const result = await form.submit();

  if (result.kind === "success") {
    compact.value = result.data.compact;
    form.fields.compact = result.data.compact;
    form.defaults();
    saved.value = true;
  }
};
</script>

<template>
  <Head :title="trans('ui.projects')">
    <link rel="canonical" :href="absolute(Projects.index)" />
  </Head>
  <header>
    <h1>{{ trans("ui.projects") }}</h1>
    <span class="count">{{
      trans("ui.project_count", { count: projects.length })
    }}</span>
  </header>
  <ul :aria-busy="loading" class="projects" :class="{ compact }">
    <li v-for="project in projects" :key="project.id">
      <Link :href="route(Projects.show, { id: project.id })">
        <span class="number">#{{ project.id }}</span>
        {{ project.name }}
        <span aria-hidden="true" class="arrow">↗</span>
      </Link>
    </li>
  </ul>
  <ProjectSearch />
  <section>
    <h2>{{ trans("ui.preferences") }}</h2>
    <form :aria-busy="form.processing" @submit.prevent="save">
      <div class="row">
        <label class="check">
          <input
            v-model="form.fields.compact"
            type="checkbox"
            :disabled="!hydrated || form.processing"
            :aria-invalid="!!form.errors.compact"
            aria-describedby="compact-error"
          />
          {{ trans("ui.compact") }}
        </label>
        <button
          type="submit"
          :disabled="!hydrated || form.processing || !form.isDirty"
        >
          {{ form.processing ? trans("ui.saving") : trans("ui.save") }}
        </button>
      </div>
      <p id="compact-error" role="alert">
        {{ form.errors.compact || form.errors._form }}
      </p>
      <p v-if="form.failure" role="alert">{{ trans("ui.save_failed") }}</p>
      <p v-else-if="saved && !form.isDirty" role="status">
        {{ trans("ui.updated") }}
      </p>
    </form>
  </section>
</template>
