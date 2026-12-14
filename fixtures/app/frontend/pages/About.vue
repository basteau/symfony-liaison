<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";

import { useRouter, useTranslator } from "#liaison";
import * as Projects from "#liaison/Controller/Projects/ProjectsController";

const { path } = useRouter();
const { trans } = useTranslator();
</script>

<template>
  <Head :title="trans('ui.about')" />
  <h1>{{ trans("ui.about") }}</h1>
  <section>
    <h2>Symfony Liaison</h2>
    <p>Symfony · Inertia · Vue</p>
    <Link :href="path(Projects.index)">{{ trans("ui.projects") }} →</Link>
  </section>
</template>
