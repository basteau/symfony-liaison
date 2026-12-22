import { http } from "@inertiajs/core";

const safe = new Set(["get", "head", "options", "query"]);

/** Every same-origin write needs the CSRF marker, and the page to return to when validation fails. */
export const signWrites = () => {
  const marker = document.querySelector<HTMLMetaElement>(
    'meta[name="liaison-csrf"]'
  );

  if (!marker?.content) {
    throw new Error("The Twig shell is missing the liaison-csrf meta tag.");
  }

  return http.onRequest((config) => {
    const { origin } = new URL(config.url, document.baseURI);
    const { location } = window;

    if (safe.has(config.method.toLowerCase()) || origin !== location.origin) {
      return config;
    }

    return {
      ...config,
      headers: {
        "X-CSRF-Token": marker.content,
        "X-Liaison-Page": location.pathname + location.search,
        ...config.headers,
      },
    };
  });
};
