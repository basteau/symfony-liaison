<script setup lang="ts">
import { http, HttpResponseError } from "@inertiajs/core";
import { Link } from "@inertiajs/vue3";
import { keepPreviousData, useQuery } from "@tanstack/vue-query";
import { computed, ref, watch } from "vue";

import { useRoutes } from "#liaison";
import type { ResponseOf } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import { useTranslator } from "#liaison/translations";

const { route } = useRoutes();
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

const { data, error, isFetching, refetch } = useQuery<
  ResponseOf<typeof Projects.search>
>(() => {
  const { method, url, locale } = route(Projects.search, {
    query: { q: trimmed.value },
  });

  return {
    queryKey: ["projects", "search", locale, url],
    queryFn: async ({ signal }) => {
      const response = await http.getClient().request({
        method,
        url,
        signal,
        headers: { Accept: "application/json" },
      });

      return JSON.parse(response.data);
    },
    enabled:
      !import.meta.env.SSR && !!trimmed.value && ready.value === trimmed.value,
    placeholderData: trimmed.value ? keepPreviousData : undefined,
    retry: false,
  };
});

const errors = computed(() => {
  if (
    !(error.value instanceof HttpResponseError) ||
    error.value.response.status !== 422
  ) {
    return null;
  }

  try {
    const payload: { errors?: { q?: string[]; _form?: string[] } } = JSON.parse(
      error.value.response.data
    );

    const { q, _form } = payload.errors ?? {};

    if (Array.isArray(q) && q[0]) {
      return { q: q[0] };
    }

    return Array.isArray(_form) && _form[0] ? { _form: _form[0] } : null;
  } catch {
    // A malformed 422 is a request failure, not a field error.
    return null;
  }
});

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
        <Link :href="route(Projects.show, { id: item.id })">{{
          item.name
        }}</Link>
      </li>
    </ul>
  </section>
</template>
