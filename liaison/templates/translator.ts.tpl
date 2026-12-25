import { createTranslator } from "@symfony/ux-translator";
import type {
  DomainsOf,
  NoParametersType,
  ParametersOf,
  ParametersType,
  RemoveIntlIcuSuffix,
} from "@symfony/ux-translator";

import { useContext } from "./context.js";
import { loadTranslations } from "./translations/loader.js";

// UX supplies the schemas; generation validates that every locale agrees.
type Catalog = Awaited<ReturnType<typeof loadTranslations>>["messages"];
type Domain = RemoveIntlIcuSuffix<DomainsOf<Catalog[keyof Catalog]>> & string;
type KeysIn<D extends string> = {
  [K in keyof Catalog]: D extends RemoveIntlIcuSuffix<DomainsOf<Catalog[K]>>
    ? K
    : never;
}[keyof Catalog] &
  string;

// A union must be narrowed before choosing independently typed parameters.
type IsUnion<T, Whole = T> = T extends Whole
  ? [Whole] extends [T]
    ? false
    : true
  : never;
type Single<T> = true extends IsUnion<T> ? never : T;
type TranslationArgs<P> = [P] extends [NoParametersType]
  ? [parameters?: P]
  : [parameters: P];

type Translate<D extends string> = <K extends KeysIn<D>>(
  id: K,
  ...args: true extends IsUnion<K> ? [never] : TranslationArgs<
    ParametersOf<
      Catalog[NoInfer<K>],
      Extract<DomainsOf<Catalog[NoInfer<K>]>, D | `${D}+intl-icu`>
    >
  >
) => string;

// Locale is fixed to the lazily loaded data. Symfony underscore parents and
// unknown-locale default fallback are handled by UX's loader (no hyphen rewrite).
export const createTrans = async (locale: string) => {
  const catalog = await loadTranslations(locale);
  const { trans } = createTranslator({
    ...catalog,
    locale,
  });

  // Only the public bound callables escape, never UX's locale/domain overrides.
  const bind = <D extends string>(domain: D): Translate<D> =>
    ((id: string, parameters?: ParametersType) =>
      trans(
        id as keyof Catalog & string,
        parameters as never,
        domain as never
      )) as Translate<D>;
  const inDomain = <D extends Domain>(domain: D & Single<D>): Translate<D> =>
    bind<D>(domain);

  return Object.assign(bind("messages"), { inDomain });
};

export function useTranslator(
  ...args: "messages" extends Domain ? [] : never
): { trans: Translate<"messages"> };
export function useTranslator<D extends Domain>(
  domain: D,
  ...guard: true extends IsUnion<D> ? [never] : []
): { trans: Translate<D> };
export function useTranslator(domain?: Domain) {
  const { trans } = useContext();
  return {
    trans: domain === undefined ? trans : trans.inDomain(domain as never),
  };
}
