import { http } from "@inertiajs/core";
import type {
  ErrorValue,
  FormComponentSlotProps,
  FormDataKeys,
  FormDataValues,
  ReloadOptions as InertiaReloadOptions,
  UseHttpSubmitOptions,
} from "@inertiajs/core";

import type { Contract, RequestOf, ResponseOf, Target } from "./endpoint.js";

type Leaf = Blob | Date | string | number | bigint | boolean | null | undefined;

/** Every field present, because an optional field still has a control and an error. */
type Filled<T> = T extends Leaf
  ? T
  : T extends readonly (infer Item)[]
    ? Filled<NonNullable<Item>>[]
    : { [K in keyof T]-?: Filled<NonNullable<T[K]>> };

/** The fields that an endpoint maps. An endpoint without input takes an empty draft. */
export type Draft<C extends Contract> =
  RequestOf<Target<C>> extends infer Body extends object
    ? Body
    : Record<never, never>;

/** The JSON that an endpoint returns. */
export type Result<C extends Contract> = ResponseOf<Target<C>>;

/** Dotted paths such as `members.0.email`, as in the generated `fields` and Symfony's errors. */
export type FieldName<C extends Contract> = FormDataKeys<Filled<Draft<C>>>;

/** A violation without a path has the key `_form`. */
export type FieldErrors<C extends Contract> = {
  [K in FieldName<C> | "_form"]?: ErrorValue;
};

type ControlName<Body, K extends FormDataKeys<Body>> = K extends unknown
  ? FormDataValues<Body, K> extends readonly unknown[]
    ? `${K}[]`
    : K
  : never;

/** The names of controls. A list control has the name `tags[]`, but its errors have the key `tags`. */
export type ResetNames<C extends Contract> =
  | boolean
  | ControlName<Filled<Draft<C>>, FieldName<C>>[];

export type FormSlot<C extends Contract> = Omit<
  FormComponentSlotProps<Filled<Draft<C>>>,
  "errors"
> & { errors: FieldErrors<C> };

/**
 * A form that belongs to one endpoint. The target is fixed when the draft is
 * created, so a draft cannot go to another endpoint.
 */
export type Bound<Form, C extends Contract, Options, Returned> = Omit<
  Form,
  | "errors"
  | "submit"
  | "get"
  | "post"
  | "put"
  | "patch"
  | "delete"
  | "query"
  | "withPrecognition"
> & {
  errors: FieldErrors<C>;
  /** Inertia would accept another target here, so its url is ruled out. */
  submit: (options?: Options & { url?: never }) => Returned;
};

/** `useHttp` has the state of `useForm`, and keeps the last response. */
export type BoundHttp<Form, C extends Contract> = Bound<
  Omit<Form, "optimistic">,
  C,
  UseHttpSubmitOptions<Result<C>, Draft<C>>,
  Promise<Result<C> | undefined>
> & { response: Result<C> | null };

/** Pass a function when the route parameters can change while the form is mounted. */
export type TargetSource<C extends Contract> = Target<C> | (() => Target<C>);

/** A page prop, or a field inside it. */
export type PropPath<Name extends string> = Name | `${Name}.${string}`;

export type ReloadOptions<Name extends string> = Omit<
  InertiaReloadOptions,
  "only" | "except" | "reset"
> & {
  only?: PropPath<Name>[];
  except?: PropPath<Name>[];
  reset?: PropPath<Name>[];
};

/** Read JSON for a query library. A failed response rejects with Inertia's `HttpResponseError`. */
export const request = async <C extends Contract & { method: "get" }>(
  { method, url }: Target<C>,
  { signal }: { signal?: AbortSignal } = {}
): Promise<Result<C>> => {
  const { data, status } = await http.getClient().request({
    method,
    url,
    signal,
    headers: { Accept: "application/json" },
  });

  // Liaison answers a null result with an empty 204.
  return JSON.parse(status === 204 ? "null" : data);
};
