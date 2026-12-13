import type { Page } from "@inertiajs/core";
import { createRouter } from "@symfony/ux-router";
import { createTranslator } from "@symfony/ux-translator";
import type { DefineComponent } from "vue";

import { defaultLocale, routes } from "./generated/routes/index.js";
import { loadTranslations } from "./generated/translations/loader.js";
import AppLayout from "./layouts/AppLayout.vue";

const pages = import.meta.glob<DefineComponent>("./pages/**/*.vue", {
  import: "default",
});

const resolvePage = (name: string) => {
  const load = pages[`./pages/${name}.vue`];

  if (!load) {
    throw new Error(`Missing frontend/pages/${name}.vue`);
  }

  return load();
};

export const createContext = async (page: Page) => {
  // SAFETY: Liaison::render includes these two strings on every page.
  const { locale, baseUrl } = page.props.liaison as {
    locale: string;
    baseUrl: string;
  };

  const { path } = createRouter({
    routes,
    defaultLocale,
    context: { baseUrl, _locale: locale },
  });

  const catalog = await loadTranslations(locale);
  const { trans } = createTranslator({ ...catalog, locale });

  return { path, trans };
};

export const preparePage = async (page: Page) => {
  const { component } = page;

  const [context, initial] = await Promise.all([
    createContext(page),
    resolvePage(component),
  ]);

  return {
    context,
    layout: () => AppLayout,
    resolve: (name: string) =>
      name === component ? initial : resolvePage(name),
  };
};
