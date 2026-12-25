<script setup lang="ts">
import { http, HttpResponseError } from "@inertiajs/core";
import type { GlobalEvent } from "@inertiajs/core";
import { Link, router, useHttp, usePage } from "@inertiajs/vue3";
import { useQueryClient } from "@tanstack/vue-query";
import { onMounted, onUnmounted, ref } from "vue";

import { useRoutes } from "#liaison";
import type { ResponseOf } from "#liaison";
import * as Projects from "#liaison/App/Controller/Projects/ProjectsController";
import { useTranslator } from "#liaison/translations";

const { route, absolute } = useRoutes();
const { trans } = useTranslator();
const page = usePage();

const session = useHttp<
  Record<never, never>,
  ResponseOf<typeof Projects.signOut>
>();

const queries = useQueryClient();
const login = new URL("login", absolute(Projects.signOut)).pathname;
const hydrated = ref(false);
let leaving = false;
const expanded = ref(true);
const notice = ref("");
const listeners: (() => void)[] = [];

const leave = () => {
  if (leaving) {
    return;
  }

  leaving = true;
  router.clearHistory();
  queries.clear();
  window.location.replace(window.location.origin + login);
};

const logout = async () => {
  notice.value = "";

  try {
    await session.submit(route(Projects.signOut), {
      onSuccess(data, response) {
        if (response.status === 204 && data === null) {
          leave();
        }
      },
    });
  } catch {
    notice.value = trans("ui.request_failed");

    return;
  }

  if (!leaving) {
    notice.value = trans("ui.request_failed");
  }
};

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
  hydrated.value = true;
  listeners.push(
    http.onError((failure) => {
      if (
        !(failure instanceof HttpResponseError) ||
        !failure.url ||
        new URL(failure.url, document.baseURI).origin !== window.location.origin
      ) {
        return;
      }

      const { status, headers } = failure.response;

      if (status === 401 && headers["x-session-required"] === "true") {
        leave();
      }
    }),
    router.on("location", (event) => {
      if (event.detail.url.href === window.location.origin + login) {
        event.preventDefault();
        leave();
      }
    }),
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
      <Link :href="route(Projects.index)" class="brand">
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
          :href="route(Projects.index)"
          :aria-current="
            page.component.startsWith('Projects/') ? 'page' : undefined
          "
        >
          {{ trans("ui.projects") }}
        </Link>
        <Link
          :href="route(Projects.about)"
          :aria-current="page.component === 'About' ? 'page' : undefined"
        >
          {{ trans("ui.about") }}
        </Link>
        <form v-if="page.props.viewer" @submit.prevent="logout">
          <button
            type="submit"
            class="link"
            :disabled="!hydrated || session.processing"
          >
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
