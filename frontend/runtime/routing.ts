import { createRouter } from "@symfony/ux-router";
import type { QueryValue, RequestContext } from "@symfony/ux-router";

import { readContext } from "./context.js";
import type { Endpoint, Target } from "./endpoint.js";

export type Wire<E extends Endpoint> = NonNullable<E["__types"]>;

export type UrlOptions<E extends Endpoint> = {
  fragment?: string;
} & (E["localized"] extends true ? { locale?: string } : { locale?: never }) &
  ([Wire<E>["query"]] extends [undefined]
    ? { query?: Record<string, QueryValue> }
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

const activeLocale = ({ routing, defaultLocale }: RoutingContext) =>
  String(routing.parameters?._locale ?? defaultLocale);

/** Capture a request context in setup; each endpoint owns only its route family. */
export const bindRouter = ({ routing, defaultLocale }: RoutingContext) => {
  const resolve = (absolute: boolean, endpoint: Endpoint, args: unknown[]) => {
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

    // Unlocalized routes must not inherit _locale as an extra query parameter.
    const context = {
      ...routing,
      parameters: endpoint.localized
        ? routing.parameters
        : { _locale: undefined },
    };

    const router = createRouter({
      routes: endpoint.routes,
      defaultLocale,
      context,
    });

    return absolute
      ? router.url(endpoint.name, parameters)
      : router.path(endpoint.name, parameters);
  };

  const path = <E extends Endpoint>(
    endpoint: E,
    ...args: RouteArgs<NoInfer<E>>
  ) => resolve(false, endpoint, args);

  const url = <E extends Endpoint>(
    endpoint: E,
    ...args: RouteArgs<NoInfer<E>>
  ) => resolve(true, endpoint, args);

  const action = <
    E extends Endpoint<unknown, unknown, unknown, unknown, string, string>,
  >(
    endpoint: E,
    ...args: RouteArgs<NoInfer<E>>
  ): Target<E> => ({
    endpoint,
    locale: activeLocale({ routing, defaultLocale }),
    method: endpoint.method,
    url: resolve(false, endpoint, args),
  });

  return { path, url, action };
};

export const useRouter = () => bindRouter(readContext<RoutingContext>());

/** Capture injection once, before event handlers and async work leave setup. */
export const bindAction = <E extends Endpoint>(
  endpoint: E,
  getContext: () => RoutingContext
) => {
  const target = (...args: RouteArgs<E>): Target<E> => {
    const context = getContext();

    return {
      endpoint,
      locale: activeLocale(context),
      method: endpoint.method,
      url: bindRouter(context).path(endpoint, ...args),
    };
  };

  target.url = (...args: RouteArgs<E>) =>
    bindRouter(getContext()).url(endpoint, ...args);

  return target;
};

export const useAction = <E extends Endpoint>(endpoint: E) => {
  const context = readContext<RoutingContext>();

  return bindAction(endpoint, () => context);
};
