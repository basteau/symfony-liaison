<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";

import { useAction, useTranslator } from "#liaison";
import index from "#liaison/App/Controller/Projects/ProjectsController/index";

const projects = useAction(index);
const { trans } = useTranslator();
</script>

<template>
  <Head :title="trans('ui.about')" />
  <h1>{{ trans("ui.about") }}</h1>
  <section>
    <h2>Symfony Liaison</h2>
    <p>Symfony · Inertia · Vue</p>
    <Link :href="projects()">{{ trans("ui.projects") }} →</Link>
  </section>
</template>
