import type {
  Target,
  QueryEndpoint,
  MutationEndpoint,
  Wire,
} from "./endpoint.js";
import { executeJson, request } from "./json.js";

/** Invalidate every locale and parameter combination of one controller action. */
export const queryPrefix = <E extends QueryEndpoint>(
  endpoint: E
): readonly ["liaison", E["name"]] => ["liaison", endpoint.name];

export interface QueryOptions {
  enabled?: boolean;
}

export const query = <E extends QueryEndpoint>(
  target: Target<E>,
  options?: QueryOptions
) => ({
  key: [
    ...queryPrefix(target.endpoint),
    target.locale,
    target.url.split("#", 1)[0],
  ] as const,
  enabled: typeof window !== "undefined" && (options?.enabled ?? true),
  query: ({ signal }: { signal: AbortSignal }) => request(target, { signal }),
});

export const mutationFn =
  <E extends MutationEndpoint>(target: Target<E>) =>
  // oxlint-disable-next-line typescript/no-invalid-void-type -- Native mutateAsync() permits no argument only for void variables.
  (body: [Wire<E>["body"]] extends [undefined] ? void : Wire<E>["body"]) =>
    executeJson(target, body);
