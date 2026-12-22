import type { DefineComponent } from "vue";

import { readContext } from "#liaison-runtime";
import type { LiaisonOptions, PageContext } from "#liaison-runtime";

import { createTrans } from "./translator";

const defaultLocale = "__LIAISON_DEFAULT_LOCALE__";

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

  const trans = await createTrans(locale);

  return { trans, routing, defaultLocale };
};

export const useContext = () =>
  readContext<Awaited<ReturnType<typeof createContext>>>();

const pages: LiaisonOptions["pages"] = {};

const groups: [RegExp, Record<string, () => Promise<DefineComponent>>][] = [
  /*__LIAISON_PAGE_GROUPS__*/
];

for (const [directory, files] of groups) {
  for (const [file, load] of Object.entries(files)) {
    const [path = "", ...folders] = directory.exec(file) ?? [];
    const name = [...folders, file.slice(path.length, -4)].join("/");

    if (Object.hasOwn(pages, name)) {
      throw new Error(
        `[Liaison] Duplicate page ${name}. Check liaison.page_dirs.`
      );
    }

    pages[name] = load;
  }
}

export const defineLiaison = (
  options: Omit<LiaisonOptions, "createContext" | "pages"> = {}
): LiaisonOptions => ({
  ...options,
  createContext,
  pages,
});
