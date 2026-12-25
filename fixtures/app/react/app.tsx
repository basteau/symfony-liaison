import { createInertiaApp } from "@inertiajs/react";

import { resolve } from "#liaison";

import { AppLayout } from "./AppLayout";

export default createInertiaApp({ resolve, layout: () => AppLayout });
