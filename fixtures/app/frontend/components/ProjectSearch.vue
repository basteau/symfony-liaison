<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { keepPreviousData, useQuery } from "@tanstack/vue-query";
import { computed, ref, watch } from "vue";

import { isValidationError, useAction, useTranslator } from "#liaison";
import search from "#liaison/App/Controller/Projects/ProjectsController/search";
import show from "#liaison/App/Controller/Projects/ProjectsController/show";
import { query } from "#liaison/tanstack";

const projectPage = useAction(show);
const searchProjects = useAction(search);
const { trans } = useTranslator();
const term = ref("");
const trimmed = computed(() => term.value.trim());

const ready = ref("");

watch(trimmed, (value, _, cleanup) => {
  const timer = setTimeout(() => {
    ready.value = value;
  }, 250);

  cleanup(() => clearTimeout(timer));
});

const target = computed(() => searchProjects({ query: { q: trimmed.value } }));

const { data, error, isFetching, refetch } = useQuery(() => ({
  ...query(target.value, {
    enabled: !!trimmed.value && ready.value === trimmed.value,
  }),
  placeholderData: trimmed.value ? keepPreviousData : undefined,
  retry: false,
}));

const errors = computed(() =>
  isValidationError(error.value, target.value) ? error.value.errors : undefined
);

const failure = computed(() => error.value && !errors.value);

const isLoading = computed(
  () => isFetching.value || (!!trimmed.value && ready.value !== trimmed.value)
);

const submit = () => {
  if (ready.value !== trimmed.value) {
    ready.value = trimmed.value;
  } else if (trimmed.value) {
    void refetch();
  }
};
</script>

<template>
  <section>
    <form role="search" :aria-busy="isLoading" @submit.prevent="submit">
      <label for="q">{{ trans("ui.search") }}</label>
      <div class="row">
        <input
          id="q"
          v-model="term"
          type="search"
          :aria-invalid="!!errors?.q"
          aria-describedby="query-error"
        />
        <button type="submit">
          {{ failure ? trans("ui.try_again") : trans("ui.search") }}
        </button>
      </div>
      <p id="query-error" role="alert">
        {{ errors?.q || errors?._form }}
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
