import { readContext } from "@kuleuven/liaison-vue";
import type { LiaisonOptions, PageContext } from "@kuleuven/liaison-vue";
import { createRouter } from "@symfony/ux-router";
import { createTranslator } from "@symfony/ux-translator";
import type {
  DomainsOf,
  LocaleOf,
  NoParametersType,
  ParametersOf,
  RemoveIntlIcuSuffix,
} from "@symfony/ux-translator";
import type { DefineComponent } from "vue";

import { defaultLocale, routes } from "./routes/index.js";
import { loadTranslations } from "./translations/loader.js";

// UX Translator supplies the key and parameter types. Require values for placeholders.
type Catalog = Awaited<ReturnType<typeof loadTranslations>>["messages"];

type TranslationArgs<P, D, L> = P extends NoParametersType
  ? [parameters?: P, domain?: D, locale?: L]
  : [parameters: P, domain?: D, locale?: L];

type Translate = <
  K extends keyof Catalog,
  D extends DomainsOf<Catalog[K]> & string,
>(
  id: K,
  ...args: TranslationArgs<
    ParametersOf<Catalog[K], D>,
    RemoveIntlIcuSuffix<D>,
    LocaleOf<Catalog[K]>
  >
) => string;

const createContext = async ({
  locale,
  baseUrl,
  scheme,
  host,
  httpPort,
  httpsPort,
}: PageContext) => {
  const routing = {
    baseUrl,
    scheme,
    host,
    httpPort,
    httpsPort,
    parameters: { _locale: locale },
  };

  const { path } = createRouter({
    routes,
    defaultLocale,
    context: routing,
  });

  const catalog = await loadTranslations(locale);

  const { trans }: { trans: Translate } = createTranslator({
    ...catalog,
    locale,
  });

  return { path, trans, routing, defaultLocale };
};

export const useContext = () =>
  readContext<Awaited<ReturnType<typeof createContext>>>();

export const defineLiaison = (
  options: Pick<LiaisonOptions, "layout" | "live"> = {}
): LiaisonOptions => ({
  ...options,
  createContext,
  pages: import.meta.glob<DefineComponent>("./pages/**/*.vue", {
    base: "../",
    import: "default",
  }),
});
