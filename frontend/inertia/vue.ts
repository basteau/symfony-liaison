/** Inertia's own functions, unchanged at runtime. Their types follow from the endpoint and the page props. */
import type { PollOptions, UseFormSubmitOptions } from "@inertiajs/core";
import * as inertia from "@inertiajs/vue3";
import type { InertiaPrecognitiveForm } from "@inertiajs/vue3";

import type { PropName } from "./props";
import type { Contract, Target } from "./runtime/endpoint";
import type {
  Bound,
  BoundHttp,
  Draft,
  FormSlot,
  PropPath,
  ReloadOptions,
  ResetNames,
  TargetSource,
} from "./runtime/inertia";

export { request } from "./runtime/inertia";

type FormProps<C extends Contract> = Omit<
  InstanceType<typeof inertia.Form>["$props"],
  "action" | "method" | "resetOnSuccess" | "resetOnError"
> & {
  action: Target<C>;
  resetOnSuccess?: ResetNames<C>;
  resetOnError?: ResetNames<C>;
};

export const Form = inertia.Form as unknown as new <C extends Contract>(
  props: FormProps<C>
) => {
  $props: FormProps<C>;
  $slots: { default?: (props: FormSlot<C>) => unknown };
};

export const useForm = inertia.useForm as unknown as <C extends Contract>(
  target: TargetSource<C>,
  data: NoInfer<Draft<C> | (() => Draft<C>)>
) => Bound<InertiaPrecognitiveForm<Draft<C>>, C, UseFormSubmitOptions, void>;

/** A validation failure can resolve without a result. Confirm a save in `onSuccess`. */
export const useHttp = inertia.useHttp as unknown as <C extends Contract>(
  target: TargetSource<C>,
  data: NoInfer<Draft<C> | (() => Draft<C>)>
) => BoundHttp<InertiaPrecognitiveForm<Draft<C>>, C>;

interface DeferredProps {
  data: PropPath<PropName> | PropPath<PropName>[];
}

export const Deferred = inertia.Deferred as unknown as new (
  props: DeferredProps
) => Omit<InstanceType<typeof inertia.Deferred>, "$props"> & {
  $props: DeferredProps;
};

export const reload = (options?: ReloadOptions<PropName>) =>
  inertia.router.reload(options);

export const usePoll = inertia.usePoll as (
  interval: number,
  requestOptions?: ReloadOptions<PropName> | (() => ReloadOptions<PropName>),
  options?: PollOptions
) => ReturnType<typeof inertia.usePoll>;
