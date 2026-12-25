<script setup lang="ts">
import { Head, Link, useHttp, useProp } from "@inertiajs/vue3";
import { onMounted, ref } from "vue";

import { usePoll, useRoutes } from "#liaison";
import type { RequestOf, ResponseOf } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import type { Props } from "#liaison/pages/Projects/Index";
import { useTranslator } from "#liaison/translations";

import ProjectSearch from "../../components/ProjectSearch.vue";

const { projects, compact: initialCompact } = defineProps<Props>();
const { loading } = useProp("projects");

usePoll<Props>(30_000, { only: ["projects"] });

const { route, absolute } = useRoutes();
const { trans } = useTranslator();
const compact = ref(initialCompact);
const failure = ref("");
const hydrated = ref(false);

onMounted(() => {
  hydrated.value = true;
});

const preferences = useHttp<
  RequestOf<typeof Projects.updatePreferences>,
  ResponseOf<typeof Projects.updatePreferences>
>({
  compact: initialCompact,
});

const save = async () => {
  failure.value = "";
  preferences.clearErrors();

  try {
    await preferences.submit(route(Projects.updatePreferences), {
      onSuccess(data) {
        compact.value = data.compact;
        preferences.compact = data.compact;
      },
      onError(errors) {
        if (!errors.compact) {
          failure.value = errors._form ?? trans("ui.save_failed");
        }
      },
    });
  } catch {
    failure.value = trans("ui.save_failed");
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
    <form :aria-busy="preferences.processing" @submit.prevent="save">
      <div class="row">
        <label class="check">
          <input
            v-model="preferences.compact"
            type="checkbox"
            :disabled="!hydrated || preferences.processing"
            :aria-invalid="!!preferences.errors.compact"
            aria-describedby="compact-error"
          />
          {{ trans("ui.compact") }}
        </label>
        <button
          type="submit"
          :disabled="
            !hydrated || preferences.processing || !preferences.isDirty
          "
        >
          {{ preferences.processing ? trans("ui.saving") : trans("ui.save") }}
        </button>
      </div>
      <p id="compact-error" role="alert">
        {{ preferences.errors.compact }}
      </p>
      <p v-if="failure" role="alert">{{ failure }}</p>
      <p
        v-else-if="preferences.wasSuccessful && !preferences.isDirty"
        role="status"
      >
        {{ trans("ui.updated") }}
      </p>
    </form>
  </section>
</template>
