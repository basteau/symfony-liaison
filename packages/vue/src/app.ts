import { getInitialPageFromDOM } from "@inertiajs/core";
import type { Page } from "@inertiajs/core";
import { createInertiaApp } from "@inertiajs/vue3";
import type { App, Component, DefineComponent } from "vue";

import { installLiaison } from "./context.js";

export interface PageContext {
  locale: string;
  baseUrl: string;
}

export interface LiaisonOptions {
  pages: Record<string, () => Promise<DefineComponent>>;
  layout?: Component;
  createContext: (
    page: PageContext
  ) => Promise<{ path: unknown; trans: unknown }>;
}

export const preparePage = async (
  { pages, layout, createContext }: LiaisonOptions,
  { component, props }: Pick<Page, "component" | "props">
) => {
  const resolve = (name: string) => {
    const load = pages[`./pages/${name}.vue`];

    if (!load) {
      throw new Error(`Missing frontend/pages/${name}.vue`);
    }

    return load();
  };

  const initial = resolve(component);

  const [context] = await Promise.all([
    // SAFETY: Liaison::render includes these two strings on every page.
    createContext(props.liaison as PageContext),
    initial,
  ]);

  return {
    ...(layout && { layout: () => layout }),
    resolve: (name: string) => (name === component ? initial : resolve(name)),
    install: (app: App) => installLiaison(app, context),
  };
};

export const mount = async (options: LiaisonOptions): Promise<void> => {
  const page = getInitialPageFromDOM<Page>("app");

  if (!page) {
    throw new Error("Missing Inertia page in the Symfony document.");
  }

  const { install, ...view } = await preparePage(options, page);

  await createInertiaApp({ page, ...view, withApp: install });
};
