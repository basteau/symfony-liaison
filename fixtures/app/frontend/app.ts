import { createInertiaApp } from "@inertiajs/vue3";
import { VueQueryPlugin } from "@tanstack/vue-query";

import { resolve } from "#liaison";

import AppLayout from "./layouts/AppLayout.vue";

import "./style.css";

export default createInertiaApp({
  resolve,
  layout: () => AppLayout,
  withApp: (app, { ssr }) => {
    // Without this, Vue logs a server error and returns a broken page.
    app.config.throwUnhandledErrorInProduction = ssr;
    app.use(VueQueryPlugin);
  },
});
