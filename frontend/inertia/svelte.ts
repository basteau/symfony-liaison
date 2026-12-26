/** Inertia's own functions, unchanged at runtime. Their types follow from the endpoint and the page props. */
import type { PollOptions, UseFormSubmitOptions } from "@inertiajs/core";
import * as inertia from "@inertiajs/svelte";
import type { InertiaPrecognitiveForm } from "@inertiajs/svelte";
import type {
  ComponentConstructorOptions,
  ComponentProps,
  Snippet,
  SvelteComponent,
} from "svelte";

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
  ComponentProps<typeof inertia.Form>,
  "action" | "method" | "resetOnSuccess" | "resetOnError" | "children"
> & {
  action: Target<C>;
  resetOnSuccess?: ResetNames<C>;
  resetOnError?: ResetNames<C>;
  children?: Snippet<[FormSlot<C>]>;
};

/** Svelte's type checker infers from the constructor, and TypeScript from the call. */
interface FormComponent {
  new <C extends Contract>(
    options: ComponentConstructorOptions<FormProps<C>>
  ): SvelteComponent<FormProps<C>>;
  <C extends Contract>(
    internals: unknown,
    props: FormProps<C>
  ): Record<never, never>;
}

export const Form = inertia.Form as unknown as FormComponent;

export const useForm = inertia.useForm as unknown as <C extends Contract>(
  target: TargetSource<C>,
  data: NoInfer<Draft<C> | (() => Draft<C>)>
) => Bound<InertiaPrecognitiveForm<Draft<C>>, C, UseFormSubmitOptions, void>;

/** A validation failure can resolve without a result. Confirm a save in `onSuccess`. */
export const useHttp = inertia.useHttp as unknown as <C extends Contract>(
  target: TargetSource<C>,
  data: NoInfer<Draft<C> | (() => Draft<C>)>
) => BoundHttp<InertiaPrecognitiveForm<Draft<C>>, C>;

type DeferredProps = Omit<ComponentProps<typeof inertia.Deferred>, "data"> & {
  data: PropPath<PropName> | PropPath<PropName>[];
};

export const Deferred = inertia.Deferred as unknown as new (
  options: ComponentConstructorOptions<DeferredProps>
) => SvelteComponent<DeferredProps>;

export const reload = (options?: ReloadOptions<PropName>) =>
  inertia.router.reload(options);

export const usePoll = inertia.usePoll as (
  interval: number,
  requestOptions?: ReloadOptions<PropName> | (() => ReloadOptions<PropName>),
  options?: PollOptions
) => ReturnType<typeof inertia.usePoll>;
