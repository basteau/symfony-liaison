<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { computed, ref } from "vue";

import { useQuery, useAction, useTranslator } from "#liaison";
import search from "#liaison/App/Controller/Projects/ProjectsController/search";
import show from "#liaison/App/Controller/Projects/ProjectsController/show";

const projectPage = useAction(show);
const searchProjects = useAction(search);
const { trans } = useTranslator();
const term = ref("");
const trimmed = computed(() => term.value.trim());

const { data, errors, failure, isLoading, refetch } = useQuery(
  () => searchProjects({ query: { q: trimmed.value } }),
  {
    enabled: () => trimmed.value !== "",
    debounce: 250,
  }
);
</script>

<template>
  <section>
    <form role="search" :aria-busy="isLoading" @submit.prevent="refetch()">
      <label for="q">{{ trans("ui.search") }}</label>
      <div class="row">
        <input
          id="q"
          v-model="term"
          type="search"
          :aria-invalid="!!errors.q"
          aria-describedby="query-error"
        />
        <button type="submit">
          {{ failure ? trans("ui.try_again") : trans("ui.search") }}
        </button>
      </div>
      <p id="query-error" role="alert">
        {{ errors.q || errors._form }}
      </p>
    </form>
    <p v-if="failure" role="alert">{{ trans("ui.search_failed") }}</p>
    <p v-else-if="isLoading && !data" role="status">
      {{ trans("ui.searching") }}
    </p>
    <p v-else-if="data?.items.length === 0" role="status">
      {{ trans("ui.no_matches") }}
    </p>
    <ul v-else-if="data" class="results" :aria-busy="isLoading">
      <li v-for="item in data.items" :key="item.id">
        <Link :href="projectPage({ id: item.id })">{{ item.name }}</Link>
      </li>
    </ul>
  </section>
</template>
