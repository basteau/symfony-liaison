<script setup lang="ts">
import { ref } from "vue";

import { Head, Link, useLiaison, usePoll, useProp } from "#liaison";
import { useUpdatePreferences } from "#liaison/api";
import type { ProjectView } from "#liaison/Dto/Frontend/ProjectView";

import ProjectSearch from "../../components/ProjectSearch.vue";

interface Props {
  projects: ProjectView[];
  compact: boolean;
}

const { projects, compact: initialCompact } = defineProps<Props>();
const { loading } = useProp("projects");

usePoll<Props>(30_000, { only: ["projects"] });

const { path, trans } = useLiaison();
const compact = ref(initialCompact);

const { http, execute, failure } = useUpdatePreferences({
  compact: initialCompact,
});

const save = async () => {
  const saved = await execute();

  if (saved) {
    compact.value = saved.compact;
  }
};
</script>

<template>
  <Head :title="trans('ui.projects')" />
  <header>
    <h1>{{ trans("ui.projects") }}</h1>
    <span class="count">{{
      trans("ui.project_count", { count: projects.length })
    }}</span>
  </header>
  <ul :aria-busy="loading" class="projects" :class="{ compact }">
    <li v-for="project in projects" :key="project.id">
      <Link :href="path('project_show', { id: project.id })">
        <span class="number">#{{ project.id }}</span>
        {{ project.name }}
        <span aria-hidden="true" class="arrow">↗</span>
      </Link>
    </li>
  </ul>
  <ProjectSearch />
  <section>
    <h2>{{ trans("ui.preferences") }}</h2>
    <form :aria-busy="http.processing" @submit.prevent="save">
      <div class="row">
        <label class="check">
          <input
            v-model="http.compact"
            type="checkbox"
            :disabled="http.processing"
            :aria-invalid="!!http.errors.compact"
            aria-describedby="compact-error"
          />
          {{ trans("ui.compact") }}
        </label>
        <button
          type="submit"
          :disabled="http.processing || http.compact === compact"
        >
          {{ http.processing ? trans("ui.saving") : trans("ui.save") }}
        </button>
      </div>
      <p id="compact-error" role="alert">
        {{ http.errors.compact || http.errors._form }}
      </p>
      <p v-if="failure" role="alert">{{ trans("ui.save_failed") }}</p>
      <p
        v-else-if="http.recentlySuccessful && http.compact === compact"
        role="status"
      >
        {{ trans("ui.updated") }}
      </p>
    </form>
  </section>
</template>
