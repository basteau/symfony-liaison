import { getInitialPageFromDOM } from "@inertiajs/core";
import type { Page } from "@inertiajs/core";
import { createInertiaApp } from "@inertiajs/vue3";
import { installLiaison } from "@kuleuven/liaison-vue";

import { preparePage } from "./context";

import "./style.css";

const page = getInitialPageFromDOM<Page>("app");

if (!page) {
  throw new Error("Missing Inertia page in the Symfony document.");
}

const { context, layout, resolve } = await preparePage(page);

await createInertiaApp({
  page,
  layout,
  resolve,
  withApp(app) {
    installLiaison(app, context);
  },
});
