import { readContext } from "@kuleuven/liaison-vue";
import type { LiaisonOptions, PageContext } from "@kuleuven/liaison-vue";
import { createRouter } from "@symfony/ux-router";
import { createTranslator } from "@symfony/ux-translator";
import type { DefineComponent } from "vue";

import { defaultLocale, routes } from "./routes/index.js";
import { loadTranslations } from "./translations/loader.js";

const createContext = async ({ locale, baseUrl }: PageContext) => {
  const { path } = createRouter({
    routes,
    defaultLocale,
    context: { baseUrl, parameters: { _locale: locale } },
  });

  const catalog = await loadTranslations(locale);
  const { trans } = createTranslator({ ...catalog, locale });

  return { path, trans };
};

export const useContext = () =>
  readContext<Awaited<ReturnType<typeof createContext>>>();

export const defineLiaison = (
  options: Pick<LiaisonOptions, "layout"> = {}
): LiaisonOptions => ({
  ...options,
  createContext,
  pages: import.meta.glob<DefineComponent>("./pages/**/*.vue", {
    base: "../",
    import: "default",
  }),
});
