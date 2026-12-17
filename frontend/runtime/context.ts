import { inject } from "vue";
import type { App } from "vue";

import type { RoutingContext } from "./routing.js";

export interface AppContext extends RoutingContext {
  trans: unknown;
}

const contextKey = Symbol("liaison");

export const installLiaison = (app: App, context: AppContext) => {
  app.provide(contextKey, context);
};

export const readContext = <T>(): T => {
  const context = inject<T>(contextKey);

  if (!context) {
    throw new Error(
      "Call Liaison composables inside a Vue component mounted by Liaison."
    );
  }

  return context;
};
