<script setup lang="ts">
import { Head, Link, useLiaison } from "#liaison";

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
