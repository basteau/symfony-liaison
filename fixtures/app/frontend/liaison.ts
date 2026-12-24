import { VueQueryPlugin } from "@tanstack/vue-query";

import { defineLiaison } from "#liaison";

import AppLayout from "./layouts/AppLayout.vue";

export default defineLiaison({
  layout: AppLayout,
  setup(app) {
    app.use(VueQueryPlugin);
  },
});
