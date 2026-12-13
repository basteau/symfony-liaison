import { inject } from "vue";
import type { App } from "vue";

const contextKey = Symbol("liaison");

export const installLiaison = (
  app: App,
  context: { path: unknown; trans: unknown }
) => {
  app.provide(contextKey, context);
};

export const useLiaison = <T>(): T => {
  const context = inject<T>(contextKey);

  if (!context) {
    throw new Error(
      "Call installLiaison(app, { path, trans }) in your Vue setup."
    );
  }

  return context;
};
