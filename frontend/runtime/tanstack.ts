import type { Target } from "./endpoint.js";
import type { Read, Write } from "./json.js";
import { query as read, mutation as write } from "./query.js";
import type { QueryOptions } from "./query.js";

export { prefix } from "./query.js";

export const query = <E extends Read>(
  target: Target<E>,
  options?: QueryOptions
) => {
  const { key, query: queryFn, enabled } = read(target, options);

  return { queryKey: key, queryFn, enabled };
};

export const mutation = <E extends Write>(target: Target<E>) => ({
  mutationFn: write(target),
});
