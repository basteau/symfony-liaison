import { createTranslator } from "@symfony/ux-translator";
import type {
  DomainsOf,
  NoParametersType,
  ParametersOf,
  ParametersType,
  RemoveIntlIcuSuffix,
} from "@symfony/ux-translator";

import { getContext } from "./runtime/context.js";
import { loadTranslations } from "./translations/loader.js";

// UX supplies the schemas; generation validates that every locale agrees.
type Catalog = Awaited<ReturnType<typeof loadTranslations>>["messages"];
type Domain = RemoveIntlIcuSuffix<DomainsOf<Catalog[keyof Catalog]>> & string;
type TranslationKey<D extends string> = {
  [K in keyof Catalog]: D extends RemoveIntlIcuSuffix<DomainsOf<Catalog[K]>>
    ? K
    : never;
}[keyof Catalog] &
  string;

type IsUnion<T, Whole = T> = T extends Whole
  ? [Whole] extends [T]
    ? false
    : true
  : never;
type Single<T> = true extends IsUnion<T> ? never : T;
type ParametersIn<K extends keyof Catalog, D extends string> = ParametersOf<
  Catalog[K],
  Extract<DomainsOf<Catalog[K]>, D | `${D}+intl-icu`>
>;
type TranslationArgs<P> = [P] extends [NoParametersType]
  ? [parameters?: P]
  : [parameters: P];
type WithParameters<K extends keyof Catalog, D extends string> =
  K extends unknown
    ? [ParametersIn<K, D>] extends [NoParametersType]
      ? never
      : K
    : never;

// A union of keys, such as `status.${status}`, must be narrowed first when one of its messages has parameters.
type Args<K extends keyof Catalog, D extends string> =
  true extends IsUnion<K>
    ? [WithParameters<K, D>] extends [never]
      ? []
      : [never]
    : TranslationArgs<ParametersIn<K, D>>;

// Accept any string at first, so that the error for a misspelled key is about the key and not about its parameters.
type Translate<D extends string> = <const K extends string>(
  id: K extends TranslationKey<D> ? K : TranslationKey<D>,
  ...args: [K] extends [TranslationKey<D>] ? Args<NoInfer<K>, D> : [parameters?: object]
) => string;

// Symfony underscore parents and unknown-locale default fallback are handled by
// UX's loader (no hyphen rewrite). The document keeps one locale for its lifetime.
export const createTrans = async (locale: string) => {
  const { trans } = createTranslator({
    ...(await loadTranslations(locale)),
    locale,
  });

  return trans as (id: string, parameters?: Record<string, string | number | Date>, domain?: string) => string;
};

// Never expose UX's own locale and domain overrides.
const bind = <D extends string>(domain: D): Translate<D> =>
  ((id: string, parameters?: ParametersType) =>
    // Generation exports this module only with a configured translator.
    getContext().trans!(id, parameters, domain)) as Translate<D>;

/** Translate in the messages domain, or bind another exported domain with inDomain(). */
export const trans = Object.assign(bind("messages"), {
  inDomain: <D extends Domain>(domain: D & Single<D>): Translate<D> =>
    bind<D>(domain),
});
