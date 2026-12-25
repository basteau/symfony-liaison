import type { Target, MutationEndpoint, Narrow } from "./endpoint.js";
import { mutationFn } from "./query.js";

export { queryPrefix, query } from "./query.js";

export const mutation = <E extends MutationEndpoint>(
  target: Target<E> & Narrow<E>
) => ({
  mutation: mutationFn(target),
});
