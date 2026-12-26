import type { Page } from "@inertiajs/core";
import { createRouter } from "@symfony/ux-router";
import type { QueryValue, RequestContext } from "@symfony/ux-router";

import { hasContext, setContext } from "./context.js";
import type { Context } from "./context.js";
import { signWrites } from "./csrf.js";
import { reportHiddenErrors } from "./errors.js";

type RequestData = Partial<RequestContext> & { locale: string };

interface App {
  pages: Record<string, () => Promise<object>>;
  defaultLocale: string;
  createTrans?: (locale: string) => Promise<Context["trans"]>;
}

export const createLiaison = ({ pages, defaultLocale, createTrans }: App) => {
  /** Load the request's locale and routing context. Pages do this themselves; tests call it. */
  const start = async ({ locale, ...routing }: RequestData) => {
    const trans = await createTrans?.(locale);

    setContext({
      trans,
      url({ name, variables, localized, routes }, params, options, absolute) {
        const parameters: Record<string, QueryValue> = {};

        for (const variable of variables) {
          if (variable in params) {
            parameters[variable] = params[variable];
          }
        }

        if (options.query !== undefined) {
          parameters._query = options.query;
        }

        if (options.fragment !== undefined) {
          parameters._fragment = options.fragment;
        }

        if (localized && options.locale !== undefined) {
          parameters._locale = options.locale;
        }

        // Unlocalized routes must not inherit _locale as an extra query parameter.
        const context = {
          ...routing,
          parameters: { _locale: localized ? locale : undefined },
        };

        const router = createRouter({ routes, defaultLocale, context });

        return absolute
          ? router.url(name, parameters)
          : router.path(name, parameters);
      },
    });
  };

  /** Inertia's resolve option, for any adapter. */
  // oxlint-disable-next-line typescript/no-explicit-any -- Each adapter names its own component type.
  const resolve = async (name: string, page?: Page): Promise<any> => {
    if (!Object.hasOwn(pages, name)) {
      throw new Error(
        `[Liaison] Cannot find page ${name}. Run liaison:generate and check liaison.page_dirs.`
      );
    }

    if (import.meta.env?.DEV) {
      for (const key of page?.rescuedProps ?? []) {
        console.warn(
          `[Liaison] The deferred prop "${key}" of ${name} failed on the server. Check the Symfony log.`
        );
      }
    }

    const component = pages[name]();

    if (!hasContext()) {
      // SAFETY: Liaison::render supplies the request context on every page.
      await start(page?.props.liaison as RequestData);

      if (typeof window !== "undefined") {
        signWrites();

        if (import.meta.env?.DEV) {
          reportHiddenErrors();
        }
      }
    }

    return component;
  };

  return { start, resolve };
};
