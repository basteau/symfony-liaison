import type { Routes } from "@symfony/ux-router";

/** A generated endpoint carries wire types without a runtime DTO schema. */
export interface Endpoint<
  Params = unknown,
  Query = unknown,
  Body = unknown,
  Result = unknown,
  Capability extends string = string,
  Method extends string | null = string | null,
  Localized extends boolean = boolean,
> {
  readonly name: string;
  readonly method: Method;
  readonly capability: Capability;
  readonly variables: readonly string[];
  readonly localized: Localized;
  readonly routes: Routes;
  readonly __types?: {
    params: Params;
    query: Query;
    body: Body;
    result: Result;
  };
}

export type WriteEndpoint<Kind extends "form" | "mutation"> = Endpoint & {
  readonly capability: Kind;
  readonly method: "post" | "put" | "patch" | "delete";
};

/** Inertia consumes url/method. The endpoint keeps transport and wire types correlated. */
export interface Target<E extends Endpoint = Endpoint> {
  readonly url: string;
  readonly locale: string;
  readonly method: E["method"];
  readonly endpoint: E;
}

export type RequestOf<T extends Target> = NonNullable<
  T["endpoint"]["__types"]
>["body"];

export type ResponseOf<T extends Target> = NonNullable<
  T["endpoint"]["__types"]
>["result"];
