<script setup lang="ts">
import { Head, Link, useProp } from "@inertiajs/vue3";
import { ref } from "vue";

import { useAction, useTranslator, usePoll, useForm } from "#liaison";
import index from "#liaison/App/Controller/Projects/ProjectsController/index";
import show from "#liaison/App/Controller/Projects/ProjectsController/show";
import updatePreferences from "#liaison/App/Controller/Projects/ProjectsController/updatePreferences";
import type { Props } from "#liaison/pages/Projects/Index";

import ProjectSearch from "../../components/ProjectSearch.vue";

const { projects, compact: initialCompact } = defineProps<Props>();
const { loading } = useProp("projects");

usePoll<Props>(30_000, { only: ["projects"] });

const list = useAction(index);
const projectPage = useAction(show);
const { trans } = useTranslator();
const compact = ref(initialCompact);

const form = useForm(useAction(updatePreferences)(), {
  compact: initialCompact,
});

const save = async () => {
  const result = await form.submit();

  if (result.kind === "success") {
    compact.value = result.data.compact;
  }
};
</script>

<template>
  <Head :title="trans('ui.projects')">
    <link rel="canonical" :href="list.url()" />
  </Head>
  <header>
    <h1>{{ trans("ui.projects") }}</h1>
    <span class="count">{{
      trans("ui.project_count", { count: projects.length })
    }}</span>
  </header>
  <ul :aria-busy="loading" class="projects" :class="{ compact }">
    <li v-for="project in projects" :key="project.id">
      <Link :href="projectPage({ id: project.id })">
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
            v-model="form.compact"
            type="checkbox"
            :disabled="form.processing"
            :aria-invalid="!!form.errors.compact"
            aria-describedby="compact-error"
          />
          {{ trans("ui.compact") }}
        </label>
        <button
          type="submit"
          :disabled="form.processing || form.compact === compact"
        >
          {{ form.processing ? trans("ui.saving") : trans("ui.save") }}
        </button>
      </div>
      <p id="compact-error" role="alert">
        {{ form.errors.compact || form.errors._form }}
      </p>
      <p v-if="form.failure" role="alert">{{ trans("ui.save_failed") }}</p>
      <p
        v-else-if="form.wasSuccessful && form.compact === compact"
        role="status"
      >
        {{ trans("ui.updated") }}
      </p>
    </form>
  </section>
</template>
