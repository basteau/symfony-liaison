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
  readonly routes: Record<
    string,
    {
      tokens: unknown[][];
      defaults: object;
      hostTokens: unknown[][];
      schemes: string[];
    }
  >;
  readonly diagnostic?: string;
  readonly __types?: {
    params: Params;
    query: Query;
    body: Body;
    result: Result;
  };
}
