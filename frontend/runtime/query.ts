import type { Target } from "./endpoint.js";
import { executeJson, request } from "./json.js";
import type { Read, Write } from "./json.js";
import type { Wire } from "./routing.js";

export const prefix = (endpoint: Read) => ["liaison", endpoint.name] as const;

export interface QueryOptions {
  enabled?: boolean;
}

export const query = <E extends Read>(
  target: Target<E>,
  options?: QueryOptions
) => ({
  key: [
    ...prefix(target.endpoint),
    target.locale,
    target.url.split("#", 1)[0],
  ] as const,
  enabled: typeof window !== "undefined" && (options?.enabled ?? true),
  query: ({ signal }: { signal: AbortSignal }) => request(target, { signal }),
});

export const mutation =
  <E extends Write>(target: Target<E>) =>
  // oxlint-disable-next-line typescript/no-invalid-void-type -- Native mutateAsync() permits no argument only for void variables.
  (body: [Wire<E>["body"]] extends [undefined] ? void : Wire<E>["body"]) =>
    executeJson<Wire<E>["result"], Wire<E>["body"]>(target, body);
