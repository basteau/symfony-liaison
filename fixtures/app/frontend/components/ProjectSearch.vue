<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { onUnmounted, watch } from "vue";

import { useProjectSearch } from "../generated/api";
import { useLiaison } from "../generated/liaison";

const { trans, path } = useLiaison();
const { http, data, failure, execute } = useProjectSearch({ q: "" });
let pending: ReturnType<typeof execute> | undefined;
let timer: ReturnType<typeof setTimeout> | undefined;
let revision = 0;

// Let cancellation settle before reusing the same Inertia request state.
const search = async () => {
  clearTimeout(timer);
  revision += 1;
  const current = revision;

  if (pending) {
    http.cancel();
    await pending;

    if (current !== revision) {
      return;
    }
  }

  pending = execute();

  try {
    await pending;
  } finally {
    pending = undefined;
  }
};

const stop = () => {
  clearTimeout(timer);
  revision += 1;
  http.cancel();
};

watch(
  () => http.q,
  () => {
    stop();
    http.clearErrors();
    http.response = null;
    failure.value = undefined;

    if (http.q?.trim()) {
      timer = setTimeout(search, 250);
    }
  }
);

onUnmounted(stop);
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
        <Link :href="path('project_show', { id: item.id })">{{
          item.name
        }}</Link>
      </li>
    </ul>
  </section>
</template>
