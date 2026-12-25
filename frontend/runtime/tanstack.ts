import type {
  Target,
  QueryEndpoint,
  MutationEndpoint,
  Narrow,
} from "./endpoint.js";
import { query as queryOptions, mutationFn } from "./query.js";
import type { QueryOptions } from "./query.js";

export { queryPrefix } from "./query.js";

export const query = <E extends QueryEndpoint>(
  target: Target<E>,
  options?: QueryOptions
) => {
  const { key, query: queryFn, enabled } = queryOptions(target, options);

  return { queryKey: key, queryFn, enabled };
};

export const mutation = <E extends MutationEndpoint>(
  target: Target<E> & Narrow<E>
) => ({
  mutationFn: mutationFn(target),
});
