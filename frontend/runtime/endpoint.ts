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

export type Wire<E extends Endpoint> = NonNullable<E["__types"]>;

export type QueryEndpoint = Endpoint & {
  readonly capability: "query";
  readonly method: "get";
};

export type WriteEndpoint<Kind extends "form" | "mutation"> = Endpoint & {
  readonly capability: Kind;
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

/** Symfony maps GET input from the query string and writes from the body. */
export type RequestOf<T extends Target> = T extends { method: "get" }
  ? Wire<T["endpoint"]>["query"]
  : Wire<T["endpoint"]>["body"];

export type ResponseOf<T extends Target> = Wire<T["endpoint"]>["result"];
