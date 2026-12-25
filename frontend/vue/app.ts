import { createInertiaApp } from "@inertiajs/vue3";

import { resolve } from "#liaison";

export default createInertiaApp({
  resolve,
  withApp(app, { ssr }) {
    // In production Vue only logs a failed render. Throw, so the browser renders the page instead.
    app.config.throwUnhandledErrorInProduction = ssr;
  },
});
