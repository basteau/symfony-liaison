export const csrfHeaders = (url: string) => {
  if (new URL(url, document.baseURI).origin !== window.location.origin) {
    throw new Error("Liaison writes require a same-origin URL.");
  }

  const marker = document.querySelector<HTMLMetaElement>(
    'meta[name="liaison-csrf"]'
  );

  if (!marker?.content) {
    throw new Error("The Twig shell is missing the liaison-csrf meta tag.");
  }

  return { "X-CSRF-Token": marker.content };
};
