<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";

import { useRouter } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import { useTranslator } from "#liaison/translations";

const { route } = useRouter();
const { trans } = useTranslator();
</script>

<template>
  <Head :title="trans('ui.about')" />
  <h1>{{ trans("ui.about") }}</h1>
  <section>
    <h2>Symfony Liaison</h2>
    <p>Symfony · Inertia · Vue</p>
    <Link :href="route(Projects.index)">{{ trans("ui.projects") }} →</Link>
  </section>
</template>
