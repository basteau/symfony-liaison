import type { Target, MutationEndpoint } from "./endpoint.js";
import { mutationFn } from "./query.js";

export { queryPrefix, query } from "./query.js";

export const mutation = <E extends MutationEndpoint>(target: Target<E>) => ({
  mutation: mutationFn(target),
});
