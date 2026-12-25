import type { QueryValue } from "@symfony/ux-router";

import type { Definition, UrlOptions } from "./endpoint.js";

/** What one request decides: its base URL and locale, hidden behind two functions. */
export interface Context {
  url: (
    route: Definition,
    params: Record<string, QueryValue>,
    options: UrlOptions,
    absolute: boolean
  ) => string;
  trans?: (
    id: string,
    parameters?: Record<string, string | number | Date>,
    domain?: string
  ) => string;
}

// Endpoints import this module, so keep it free of runtime imports. Otherwise a
// bundler retains every endpoint of a controller wherever one of them is used.
let active: Context | undefined;

/** The browser sets this once per document. The server sets it for one render at a time. */
export const setContext = (context: Context | undefined) => {
  active = context;
};

export const hasContext = () => active !== undefined;

export const getContext = (): Context => {
  if (!active) {
    throw new Error(
      "[Liaison] No request context yet. Build URLs and translate after the page starts, not while a module loads. In a test, call start() first."
    );
  }

  return active;
};
