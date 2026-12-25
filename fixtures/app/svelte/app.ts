import { createInertiaApp } from "@inertiajs/svelte";

import { resolve } from "#liaison";

import AppLayout from "./AppLayout.svelte";

export default createInertiaApp({ resolve, layout: () => AppLayout });
