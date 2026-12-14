<script setup lang="ts">
import { Head, Link, useProp } from "@inertiajs/vue3";
import { ref } from "vue";

import { useRouter, useTranslator, usePoll, useMutation } from "#liaison";
import * as Projects from "#liaison/Controller/Projects/ProjectsController";
import type { ProjectView } from "#liaison/Dto/Frontend/ProjectView";

import ProjectSearch from "../../components/ProjectSearch.vue";

interface Props {
  projects: ProjectView[];
  compact: boolean;
}

const { projects, compact: initialCompact } = defineProps<Props>();
const { loading } = useProp("projects");

usePoll<Props>(30_000, { only: ["projects"] });

const { path, url } = useRouter();
const { trans } = useTranslator();
const compact = ref(initialCompact);

const draftCompact = ref(initialCompact);
const savedNotice = ref(false);

const { mutate, failure, errors, isLoading } = useMutation(
  Projects.updatePreferences
);

const save = async () => {
  savedNotice.value = false;
  const saved = await mutate({ compact: draftCompact.value });

  if (saved !== undefined) {
    compact.value = saved.compact;
    savedNotice.value = true;
  }
};
</script>

<template>
  <Head :title="trans('ui.projects')">
    <link rel="canonical" :href="url(Projects.index)" />
  </Head>
  <header>
    <h1>{{ trans("ui.projects") }}</h1>
    <span class="count">{{
      trans("ui.project_count", { count: projects.length })
    }}</span>
  </header>
  <ul :aria-busy="loading" class="projects" :class="{ compact }">
    <li v-for="project in projects" :key="project.id">
      <Link :href="path(Projects.show, { id: project.id })">
        <span class="number">#{{ project.id }}</span>
        {{ project.name }}
        <span aria-hidden="true" class="arrow">↗</span>
      </Link>
    </li>
  </ul>
  <ProjectSearch />
  <section>
    <h2>{{ trans("ui.preferences") }}</h2>
    <form :aria-busy="isLoading" @submit.prevent="save">
      <div class="row">
        <label class="check">
          <input
            v-model="draftCompact"
            type="checkbox"
            :disabled="isLoading"
            :aria-invalid="!!errors.compact"
            aria-describedby="compact-error"
          />
          {{ trans("ui.compact") }}
        </label>
        <button type="submit" :disabled="isLoading || draftCompact === compact">
          {{ isLoading ? trans("ui.saving") : trans("ui.save") }}
        </button>
      </div>
      <p id="compact-error" role="alert">
        {{ errors.compact || errors._form }}
      </p>
      <p v-if="failure" role="alert">{{ trans("ui.save_failed") }}</p>
      <p v-else-if="savedNotice && draftCompact === compact" role="status">
        {{ trans("ui.updated") }}
      </p>
    </form>
  </section>
</template>
