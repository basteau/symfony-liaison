import { createRouter as createUxRouter } from "@symfony/ux-router";
import type { QueryValue, RequestContext } from "@symfony/ux-router";

import { readContext } from "./context.js";
import type { Endpoint, Narrow, Target, Wire } from "./endpoint.js";

export type UrlOptions<E extends Endpoint> = {
  fragment?: string;
} & (E["localized"] extends true
  ? { locale?: Wire<E>["locale"] }
  : { locale?: never }) &
  ([Wire<E>["query"]] extends [undefined]
    ? { query?: never }
    : undefined extends Wire<E>["query"]
      ? { query?: Wire<E>["query"] }
      : { query: Wire<E>["query"] });

export type OptionsArgs<O> =
  Record<never, never> extends O ? [options?: O] : [options: O];

export type RouteArgs<E extends Endpoint, O = UrlOptions<E>> = [
  Wire<E>["params"],
] extends [undefined]
  ? OptionsArgs<O>
  : Record<never, never> extends Wire<E>["params"]
    ? Record<never, never> extends O
      ? [params?: Wire<E>["params"], options?: O]
      : [params: Wire<E>["params"], options: O]
    : [params: Wire<E>["params"], ...options: OptionsArgs<O>];

export interface RoutingContext {
  routing: Partial<RequestContext>;
  defaultLocale: string;
}

export const createRouter = (getContext: () => RoutingContext) => {
  const resolve = (absolute: boolean, endpoint: Endpoint, args: unknown[]) => {
    const { routing, defaultLocale } = getContext();

    // SAFETY: RouteArgs accepts only the generated parameter object in this position.
    const params = (endpoint.variables.length ? args[0] : undefined) as
      | Record<string, string | number | undefined>
      | undefined;

    // SAFETY: RouteArgs determines the options position from generated variables.
    const options = (args[endpoint.variables.length ? 1 : 0] ?? {}) as {
      query?: Record<string, QueryValue>;
      fragment?: string;
      locale?: string;
    };

    const parameters: Record<string, QueryValue> = {};

    for (const variable of endpoint.variables) {
      if (params && variable in params) {
        parameters[variable] = params[variable];
      }
    }

    if (options.query !== undefined) {
      parameters._query = options.query;
    }

    if (options.fragment !== undefined) {
      parameters._fragment = options.fragment;
    }

    if (endpoint.localized && options.locale !== undefined) {
      parameters._locale = options.locale;
    }

    const activeLocale = routing.parameters?._locale ?? defaultLocale;
    const locale = String(parameters._locale ?? activeLocale);

    // Unlocalized routes must not inherit _locale as an extra query parameter.
    const context = {
      ...routing,
      parameters: {
        ...routing.parameters,
        _locale: endpoint.localized ? activeLocale : undefined,
      },
    };

    const router = createUxRouter({
      routes: endpoint.routes,
      defaultLocale,
      context,
    });

    const url = absolute
      ? router.url(endpoint.name, parameters)
      : router.path(endpoint.name, parameters);

    return { locale, url };
  };

  const absolute = <E extends Endpoint>(
    endpoint: E & Narrow<E>,
    ...args: RouteArgs<NoInfer<E>>
  ) => resolve(true, endpoint, args).url;

  const route = <E extends Endpoint>(
    endpoint: E & Narrow<E>,
    ...args: RouteArgs<NoInfer<E>>
  ): Target<E> => ({
    endpoint,
    method: endpoint.method,
    ...resolve(false, endpoint, args),
  });

  return { route, absolute };
};

/** Capture injection once, before event handlers and async work leave setup. */
export const useRouter = () => {
  const context = readContext<RoutingContext>();

  return createRouter(() => context);
};
