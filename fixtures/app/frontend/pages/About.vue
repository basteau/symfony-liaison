<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";

import { useLiaison } from "../generated/liaison";

const { path, trans } = useLiaison();
</script>

<template>
  <Head :title="trans('ui.about')" />
  <h1>{{ trans("ui.about") }}</h1>
  <section>
    <h2>Symfony Liaison</h2>
    <p>Symfony · Inertia · Vue</p>
    <Link :href="path('project_index')">{{ trans("ui.projects") }} →</Link>
  </section>
</template>
