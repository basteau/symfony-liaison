import { createTranslator } from "@symfony/ux-translator";
import type {
  DomainsOf,
  LocaleOf,
  NoParametersType,
  ParametersOf,
  RemoveIntlIcuSuffix,
} from "@symfony/ux-translator";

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

export const createTrans = async (locale: string) => {
  const catalog = await loadTranslations(locale);

  const { trans }: { trans: Translate } = createTranslator({
    ...catalog,
    locale,
  });

  return trans;
};
