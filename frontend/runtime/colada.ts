import type { Target } from "./endpoint.js";
import type { Write } from "./json.js";
import { mutation as write } from "./query.js";

export { prefix, query } from "./query.js";

export const mutation = <E extends Write>(target: Target<E>) => ({
  mutation: write(target),
});
