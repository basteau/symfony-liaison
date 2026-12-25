/**
 * The props a page component accepts, by shape: a Vue constructor, a Svelte 5
 * component (internals, props) or a function of props, such as React's.
 */
// oxlint-disable anti-slop/no-unknown-returns -- A framework decides what its component returns.
export type PropsOf<C> = C extends abstract new (...args: never) => {
  $props: infer P;
}
  ? P
  : C extends (...args: infer A) => unknown
    ? A extends [infer _Internals, infer P]
      ? P
      : A extends [infer P]
        ? P
        : unknown
    : unknown;

/**
 * A type error here means that Symfony sends something other than the component expects.
 * Every page receives errors, so a page that declares no props still shares one with Symfony.
 */
export type Check<
  Component,
  Sent extends PropsOf<Component> & { errors?: unknown },
> = Sent;
