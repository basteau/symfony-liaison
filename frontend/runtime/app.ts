import { getInitialPageFromDOM } from "@inertiajs/core";
import type {
  HeadManagerTitleCallback,
  Page,
  ProgressOptions,
} from "@inertiajs/core";
import { createInertiaApp } from "@inertiajs/vue3";
import { camelize } from "vue";
import type { App, Component, DefineComponent } from "vue";

import { installLiaison } from "./context.js";
import type { AppContext } from "./context.js";
import { signWrites } from "./csrf.js";

export interface PageContext {
  locale: string;
  baseUrl: string;
  scheme: string;
  host: string;
  httpPort: number;
  httpsPort: number;
}

export interface LiaisonOptions {
  pages: Record<string, () => Promise<DefineComponent>>;
  layout?: Component;
  /** Add an app name to page titles, as in (title) => `${title} · My app`. */
  title?: HeadManagerTitleCallback;
  /** Style the loading bar, or pass false to hide it. */
  progress?: ProgressOptions | false;
  /** Install Vue plugins. Runs once per app, so also for every server-rendered page. */
  setup?: (app: App) => void;
  createContext: (page: PageContext) => Promise<AppContext>;
}

type PageData = Pick<Page, "props" | "deferredProps" | "sharedProps"> &
  Partial<Pick<Page, "rescuedProps">>;

// Inertia resolves pages after merging partial reloads. Vue handles value types.
const warnMissingProps = (
  name: string,
  component: DefineComponent,
  {
    props,
    deferredProps,
    rescuedProps = [],
    sharedProps = ["errors", "liaison"],
  }: PageData
) => {
  for (const key of rescuedProps) {
    console.warn(
      `[Liaison] The deferred prop "${key}" of ${name}.vue failed on the server. Check the Symfony log.`
    );
  }

  const keys = Object.keys(props);
  const received = new Set(keys.map(camelize));

  for (const [key, option] of Object.entries(component.props ?? {})) {
    if (
      !(option instanceof Object && "required" in option && option.required) ||
      received.has(camelize(key))
    ) {
      continue;
    }

    const deferred = Object.values(deferredProps ?? {})
      .flat()
      .map(camelize);

    const sent = keys.filter((prop) => !sharedProps.includes(prop));

    const hint = deferred.includes(camelize(key))
      ? `This prop is deferred. Mark it optional (${key}?) in defineProps() and use <Deferred>.`
      : `render('${name}', …) sent ${sent.join(", ") || "no page props"}. Check the key in render() and defineProps().`;

    console.warn(`[Liaison] ${name}.vue requires the prop "${key}". ${hint}`);
  }
};

export const preparePage = async (
  { pages, layout, title, setup, createContext }: LiaisonOptions,
  { component, props }: Pick<Page, "component" | "props">
) => {
  const loadPage = (name: string) => {
    const load = pages[name];

    if (!Object.hasOwn(pages, name)) {
      throw new Error(
        `[Liaison] Cannot find ${name}.vue. Check liaison.page_dirs and the name and capitalization in render('${name}').`
      );
    }

    return load();
  };

  const initial = loadPage(component);

  const [context] = await Promise.all([
    // SAFETY: Liaison::render supplies the request context on every page.
    createContext(props.liaison as PageContext),
    initial,
  ]);

  return {
    ...(layout && { layout: () => layout }),
    ...(title && { title }),
    async resolve(name: string, page?: PageData) {
      const view = await (name === component ? initial : loadPage(name));

      if (import.meta.env?.DEV && page) {
        warnMissingProps(name, view, page);
      }

      return view;
    },
    install(app: App) {
      installLiaison(app, context);
      setup?.(app);
    },
  };
};

export const mount = async (options: LiaisonOptions): Promise<void> => {
  const page = getInitialPageFromDOM<Page>("app");

  if (!page) {
    throw new Error("Missing Inertia page in the Symfony document.");
  }

  signWrites();

  const { install, ...view } = await preparePage(options, page);

  await createInertiaApp({
    page,
    ...view,
    progress: options.progress,
    withApp: install,
  });
};
