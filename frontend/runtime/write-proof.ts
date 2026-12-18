export const writeProof = (url: string) => {
  if (new URL(url, document.baseURI).origin !== window.location.origin) {
    throw new Error("Liaison writes require a same-origin URL.");
  }

  const marker = document.querySelector<HTMLMetaElement>(
    'meta[name="liaison-csrf"]'
  );

  if (!marker?.content) {
    throw new Error("The Twig shell is missing the liaison-csrf meta tag.");
  }

  const name = marker.content;

  if (marker.dataset?.doubleSubmit === undefined) {
    return { headers: { "X-CSRF-Token": name } };
  }

  // Symfony's stateless CSRF recipe uses a distinct cookie per concurrent write.
  const nonce = btoa(
    String.fromCodePoint(...crypto.getRandomValues(new Uint8Array(18)))
  );

  const secure = window.location.protocol === "https:";
  const cookie = `${(secure ? "__Host-" : "") + name}_${nonce}`;
  const attributes = `Path=/; SameSite=Strict${secure ? "; Secure" : ""}`;

  const setCookie = (value: string, seconds: number) => {
    // oxlint-disable-next-line unicorn/no-document-cookie -- Symfony needs the cookie synchronously before the Inertia visit.
    document.cookie = `${cookie}=${value}; ${attributes}; Max-Age=${seconds}`;
  };

  return {
    headers: { "X-CSRF-Token": nonce, [name]: nonce },
    start() {
      setCookie(name, 120);
    },
    clear() {
      setCookie("", 0);
    },
  };
};
