import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";

import { afterEach, beforeEach, describe, expect, it } from "vitest";

import { setContext } from "../../frontend/runtime/context.js";
import { endpoint } from "../../frontend/runtime/endpoint.js";
import type { Definition } from "../../frontend/runtime/endpoint.js";
import { createLiaison } from "../../frontend/runtime/start.js";

const { start } = createLiaison({ pages: {}, defaultLocale: "en" });

const request = {
  locale: "en",
  baseUrl: "/sub",
  host: "origin.test",
  scheme: "http",
  httpPort: 8080,
  httpsPort: 8443,
};

const cases: {
  definition: Definition;
  params: Record<string, string>;
  options: { fragment?: string };
  path: string;
  url: string;
}[] = JSON.parse(
  execFileSync(
    "php",
    [fileURLToPath(new URL("fixtures/routing.php", import.meta.url))],
    { encoding: "utf-8" }
  )
);

interface Item {
  method: "get";
  params: Record<string, string>;
}

const localized = () => {
  const found = cases.find(({ definition }) => definition.localized);

  if (!found) {
    throw new Error("The PHP fixture has no localized route.");
  }

  return endpoint<Item & { locale: "en" | "fr" | "fr_CA" }>(found.definition);
};

describe("Symfony routing parity", () => {
  beforeEach(() => start(request));
  afterEach(() => setContext(undefined));

  it.each(cases)(
    "matches Symfony for $definition.name: $path",
    ({ definition, params, options, path, url }) => {
      const action = endpoint<Item>(definition);

      expect(
        action({ ...params, ignored: "must not leak" }, options)
      ).toStrictEqual({ url: path, method: "get" });
      expect(action.absolute(params, options)).toBe(url);
    }
  );

  it("takes options first when a route has no parameters", () => {
    const [{ definition }] = cases;

    const action = endpoint<{ method: "get" }>({
      ...definition,
      variables: [],
    });

    expect(action({ fragment: "top" }).url).toBe("/sub/items#top");
  });

  it("reads the origin and locale of the current request on every call", async () => {
    const item = endpoint<Item>(cases[0].definition);
    const show = localized();
    const params = { id: "42" };
    expect([item.absolute({}), show(params).url]).toStrictEqual([
      "http://origin.test:8080/sub/items",
      "/sub/items/42",
    ]);

    await start({
      ...request,
      locale: "fr",
      host: "second.test",
      httpPort: 9000,
    });
    expect(item.absolute({})).toBe("http://second.test:9000/sub/items");
    expect(show(params).url).toBe("/sub/articles/42");
    expect(show(params, { locale: "en" }).url).toBe("/sub/items/42");
    expect(show(params, { locale: "fr_CA", fragment: "top" }).url).toBe(
      "/sub/articles/42#top"
    );
  });

  it("explains a URL that is built before the page starts", () => {
    setContext(undefined);
    expect(() => localized()({ id: "42" })).toThrow("In a test, call start()");
  });
});
