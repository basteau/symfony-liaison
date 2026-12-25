import type { Routes } from "@symfony/ux-router";

/** A generated endpoint carries wire types without a runtime DTO schema. */
export interface Endpoint<
  Params = unknown,
  Query = unknown,
  Body = unknown,
  Result = unknown,
  Kind extends string = string,
  Method extends string = string,
  Localized extends boolean = boolean,
  Name extends string = string,
  Locale extends string = string,
> {
  readonly name: Name;
  readonly method: Method;
  readonly kind: Kind;
  readonly uploads?: Readonly<Record<string, boolean>>;
  readonly filesOnly?: boolean;
  readonly bodyless?: boolean;
  readonly variables: readonly string[];
  readonly localized: Localized;
  readonly routes: Routes;
  readonly __types?: {
    params: Params;
    query: Query;
    body: Body;
    result: Result;
    locale: Locale;
  };
}

export type Wire<E extends Endpoint> = NonNullable<E["__types"]>;

/** A union cannot correlate a particular endpoint with its own arguments. */
export type Narrow<E, Whole = E> = E extends unknown
  ? [Whole] extends [E]
    ? unknown
    : never
  : never;

export type QueryEndpoint = Endpoint & {
  readonly kind: "query";
  readonly method: "get";
};

export type WriteEndpoint<Kind extends "redirect" | "mutation"> = Endpoint & {
  readonly kind: Kind;
  readonly method: "post" | "put" | "patch" | "delete";
};

export type MutationEndpoint = WriteEndpoint<"mutation">;

/** Inertia consumes url/method. The endpoint keeps transport and wire types correlated. */
export interface Target<E extends Endpoint = Endpoint> {
  readonly url: string;
  readonly locale: string;
  readonly method: E["method"];
  readonly endpoint: E;
}

type EndpointOf<T extends Endpoint | Target> = T extends Target
  ? T["endpoint"]
  : T extends Endpoint
    ? T
    : never;

export type ParamsOf<T extends Endpoint | Target> = Wire<
  EndpointOf<T>
>["params"];

export type QueryOf<T extends Endpoint | Target> = Wire<EndpointOf<T>>["query"];

/** Symfony maps GET input from the query string and writes from the body. */
export type RequestOf<T extends Endpoint | Target> = T extends { method: "get" }
  ? QueryOf<T>
  : Wire<EndpointOf<T>>["body"];

export type ResponseOf<T extends Endpoint | Target> = Wire<
  EndpointOf<T>
>["result"];
