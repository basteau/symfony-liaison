<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { watch } from "vue";

import { useRouter, useTranslator } from "#liaison";
import { useProjectSearch } from "#liaison/api";
import * as Projects from "#liaison/Controller/Projects/ProjectsController";

const { path } = useRouter();
const { trans } = useTranslator();

const { http, data, failure, clearResult, execute } = useProjectSearch({
  q: "",
});

let timer: ReturnType<typeof setTimeout> | undefined;

const search = () => {
  clearTimeout(timer);

  return execute();
};

watch(
  () => http.q,
  (query, _, onCleanup) => {
    clearResult();

    if (query?.trim()) {
      timer = setTimeout(search, 250);
      onCleanup(() => clearTimeout(timer));
    }
  }
);
</script>

<template>
  <section>
    <form role="search" :aria-busy="http.processing" @submit.prevent="search">
      <label for="q">{{ trans("ui.search") }}</label>
      <div class="row">
        <input
          id="q"
          v-model="http.q"
          type="search"
          :aria-invalid="!!http.errors.q"
          aria-describedby="query-error"
        />
        <button type="submit" :disabled="http.processing">
          {{ failure ? trans("ui.try_again") : trans("ui.search") }}
        </button>
      </div>
      <p id="query-error" role="alert">
        {{ http.errors.q || http.errors._form }}
      </p>
    </form>
    <p v-if="http.processing" role="status">{{ trans("ui.searching") }}</p>
    <p v-else-if="failure" role="alert">{{ trans("ui.search_failed") }}</p>
    <p v-else-if="data?.items.length === 0" role="status">
      {{ trans("ui.no_matches") }}
    </p>
    <ul v-else-if="data" class="results">
      <li v-for="item in data.items" :key="item.id">
        <Link :href="path(Projects.show, { id: item.id })">{{
          item.name
        }}</Link>
      </li>
    </ul>
  </section>
</template>
