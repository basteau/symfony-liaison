import { readContext } from "@kuleuven/liaison-vue";
import type { LiaisonOptions, PageContext } from "@kuleuven/liaison-vue";
import { createTranslator } from "@symfony/ux-translator";
import type {
  DomainsOf,
  LocaleOf,
  NoParametersType,
  ParametersOf,
  RemoveIntlIcuSuffix,
} from "@symfony/ux-translator";
import type { DefineComponent } from "vue";

import { loadTranslations } from "./translations/loader.js";

const defaultLocale = "__LIAISON_DEFAULT_LOCALE__";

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

  const catalog = await loadTranslations(locale);

  const { trans }: { trans: Translate } = createTranslator({
    ...catalog,
    locale,
  });

  return { trans, routing, defaultLocale };
};

export const useContext = () =>
  readContext<Awaited<ReturnType<typeof createContext>>>();

const pages: LiaisonOptions["pages"] = {};

const groups: [string, Record<string, () => Promise<DefineComponent>>][] = [
  /*__LIAISON_PAGE_GROUPS__*/
];

for (const [prefix, files] of groups) {
  for (const [file, load] of Object.entries(files)) {
    const name = prefix + file.slice(2, -4);

    if (Object.hasOwn(pages, name)) {
      throw new Error(
        `[Liaison] Duplicate page ${name}. Check liaison.page_dirs.`
      );
    }

    pages[name] = load;
  }
}

export const defineLiaison = (
  options: Pick<LiaisonOptions, "layout" | "live"> = {}
): LiaisonOptions => ({
  ...options,
  createContext,
  pages,
});
