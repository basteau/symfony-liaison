<script setup lang="ts">
import type { GlobalEvent } from "@inertiajs/core";
import { Link, router, usePage } from "@inertiajs/vue3";
import { onMounted, onUnmounted, ref } from "vue";

import { useForm, useAction, useTranslator } from "#liaison";
import about from "#liaison/App/Controller/Projects/ProjectsController/about";
import index from "#liaison/App/Controller/Projects/ProjectsController/index";
import signOut from "#liaison/App/Controller/Projects/ProjectsController/signOut";

const projects = useAction(index);
const aboutPage = useAction(about);
const { trans } = useTranslator();
const page = usePage();
const session = useForm(useAction(signOut)(), {});
const expanded = ref(true);
const notice = ref("");
const listeners: (() => void)[] = [];

const report = (event: Event) => {
  event.preventDefault();
  notice.value = trans("ui.request_failed");
};

const reportException = (event: GlobalEvent<"httpException">) => {
  // Symfony answered with the Error page, which Inertia shows by itself.
  if (event.detail.response.headers["x-inertia"] !== "true") {
    report(event);
  }
};

onMounted(() => {
  listeners.push(
    router.on("networkError", report),
    router.on("httpException", reportException),
    router.on("start", () => {
      notice.value = "";
    })
  );
});

onUnmounted(() => {
  for (const stop of listeners) {
    stop();
  }
});
</script>

<template>
  <div class="shell">
    <aside>
      <Link :href="projects()" class="brand">
        <span aria-hidden="true">L</span> Liaison
      </Link>
      <p v-if="page.props.viewer">
        {{ trans("ui.greeting", { "%name%": page.props.viewer }) }}
      </p>
      <button
        type="button"
        class="nav-toggle"
        aria-controls="sections"
        :aria-expanded="expanded"
        @click="expanded = !expanded"
      >
        {{ trans("ui.navigation") }}
        <span aria-hidden="true">{{ expanded ? "−" : "+" }}</span>
      </button>
      <nav id="sections" v-show="expanded">
        <Link
          :href="projects()"
          :aria-current="
            page.component.startsWith('Projects/') ? 'page' : undefined
          "
        >
          {{ trans("ui.projects") }}
        </Link>
        <Link
          :href="aboutPage()"
          :aria-current="page.component === 'About' ? 'page' : undefined"
        >
          {{ trans("ui.about") }}
        </Link>
        <form v-if="page.props.viewer" v-bind="session.bind">
          <button type="submit" class="link" :disabled="session.processing">
            {{ trans("ui.sign_out") }}
          </button>
        </form>
      </nav>
    </aside>
    <main>
      <p v-if="notice" role="alert">{{ notice }}</p>
      <p v-if="page.flash.saved" role="status">{{ trans("ui.updated") }}</p>
      <slot />
    </main>
  </div>
</template>
