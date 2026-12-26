import type { QueryValue, Routes } from "@symfony/ux-router";

import { getContext } from "./context.js";

/** What Symfony declares about one route. Members without a declaration are absent. */
export interface Contract {
  method: "get" | "post" | "put" | "patch" | "delete";
  params?: object;
  query?: object;
  body?: unknown;
  result?: unknown;
  locale?: string;
}

type Member<C, K extends string> = K extends keyof C ? C[K] : undefined;

type Options<C> = { fragment?: string } & (C extends { locale: infer L }
  ? { locale?: L }
  : { locale?: never }) &
  (C extends { query: infer Q }
    ? { query: Q }
    : C extends { query?: infer Q }
      ? { query?: Q }
      : { query?: never });

type OptionsArgs<C> =
  Record<never, never> extends Options<C>
    ? [options?: Options<C>]
    : [options: Options<C>];

export type Args<C> = C extends { params: infer P }
  ? Record<never, never> extends P & Options<C>
    ? [params?: P, options?: Options<C>]
    : [params: P, ...options: OptionsArgs<C>]
  : OptionsArgs<C>;

/** The URL and method that Inertia expects. The type also remembers what the endpoint receives and returns. */
export interface Target<C extends Contract = Contract> {
  url: string;
  method: C["method"];
  /** Types only. This property never exists at runtime. */
  readonly contract?: C;
}

/** The name of a control and the attributes that follow from its PHP type and constraints. */
export interface FieldAttributes {
  readonly name: string;
  readonly type?: string;
  readonly required?: boolean;
  readonly minlength?: number;
  readonly maxlength?: number;
  readonly minLength?: number;
  readonly maxLength?: number;
  readonly min?: number;
  readonly max?: number;
  readonly step?: string;
  readonly accept?: string;
  readonly multiple?: boolean;
}

export interface Endpoint<C extends Contract = Contract> {
  /** The URL and method, for Inertia's Link, Form, useForm, useHttp and router. */
  (...args: Args<C>): Target<C>;
  /** The full URL, for sharing or a canonical link. */
  absolute: (...args: Args<C>) => string;
  /** Types only. This property never exists at runtime. */
  readonly contract?: C;
}

interface Typed {
  readonly contract?: unknown;
}

type ContractOf<E extends Typed> = NonNullable<E["contract"]>;

export type ParamsOf<E extends Typed> = Member<ContractOf<E>, "params">;

export type QueryOf<E extends Typed> = Member<ContractOf<E>, "query">;

/** The fields a controller maps: the query of a GET, otherwise the body. */
export type RequestOf<E extends Typed> =
  ContractOf<E> extends { method: "get" }
    ? NonNullable<Member<ContractOf<E>, "query">>
    : Member<ContractOf<E>, "body">;

export type ResponseOf<E extends Typed> = Member<ContractOf<E>, "result">;

export interface Definition {
  name: string;
  method: string;
  variables: readonly string[];
  localized: boolean;
  routes: Routes;
}

export interface UrlOptions {
  query?: Record<string, QueryValue>;
  fragment?: string;
  locale?: string;
}

export const endpoint = <C extends Contract>(
  route: Definition
): Endpoint<C> => {
  const url = (absolute: boolean, args: unknown[]) => {
    // SAFETY: Args puts the route parameters first only when the route has variables.
    const [params, options] = (
      route.variables.length > 0 ? args : [undefined, args[0]]
    ) as [Record<string, QueryValue>?, UrlOptions?];

    return getContext().url(route, params ?? {}, options ?? {}, absolute);
  };

  // SAFETY: Generation writes the contract and the definition from the same route.
  // oxlint-disable-next-line anti-slop/no-chained-type-assertions -- An unresolved C cannot be compared with the loose arguments.
  return Object.assign(
    (...args: unknown[]) => ({ url: url(false, args), method: route.method }),
    { absolute: (...args: unknown[]) => url(true, args) }
  ) as unknown as Endpoint<C>;
};
