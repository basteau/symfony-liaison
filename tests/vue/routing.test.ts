import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";

import { describe, expect, it } from "vitest";

import type { Endpoint } from "../../frontend/runtime/endpoint.js";
import { query, queryPrefix } from "../../frontend/runtime/query.js";
import { createRouter } from "../../frontend/runtime/routing.js";

const context = {
  defaultLocale: "en",
  routing: {
    baseUrl: "/sub",
    host: "origin.test",
    scheme: "http",
    httpPort: 8080,
    httpsPort: 8443,
    parameters: { _locale: "en" },
  },
};

const cases: {
  endpoint: Endpoint;
  params: object;
  options: object;
  path: string;
  url: string;
}[] = JSON.parse(
  execFileSync(
    "php",
    [fileURLToPath(new URL("fixtures/routing.php", import.meta.url))],
    { encoding: "utf-8" }
  )
);

describe("Symfony routing parity", () => {
  it.each(cases)(
    "matches Symfony for $endpoint.name: $path",
    ({ endpoint, params, options, path, url }) => {
      const { route, absolute } = createRouter(() => context);

      const target = route(
        endpoint,
        { ...params, ignored: "must not leak" },
        options
      );

      expect(target).toMatchObject({ endpoint, method: "get", url: path });
      expect(absolute(endpoint, params, options)).toBe(url);
    }
  );

  it("captures independent request origins", () => {
    const first = createRouter(() => context);

    const second = createRouter(() => ({
      ...context,
      routing: { ...context.routing, host: "second.test", httpPort: 9000 },
    }));

    const [{ endpoint }] = cases;
    expect(first.absolute(endpoint, {})).toBe(
      "http://origin.test:8080/sub/items"
    );
    expect(second.absolute(endpoint, {})).toBe(
      "http://second.test:9000/sub/items"
    );
    expect(first.absolute(endpoint, {})).toBe(
      "http://origin.test:8080/sub/items"
    );
  });

  it("requires a single endpoint and accepts only its mapped options", () => {
    type Page<Name extends string> = Endpoint<
      undefined,
      undefined,
      undefined,
      unknown,
      "page",
      "get",
      true,
      Name,
      "fr" | "fr_CA"
    >;

    const { route, absolute } = createRouter(() => context);

    const check = (page: Page<"one">, union: Page<"one"> | Page<"two">) => {
      route(page, { locale: "fr_CA" });
      // @ts-expect-error No query mapping exists.
      route(page, { query: { extra: true } });
      // @ts-expect-error No locale variant or parent matches.
      absolute(page, { locale: "de" });
      // @ts-expect-error Narrow by endpoint name first.
      route(union);
      // @ts-expect-error Absolute URLs require the same narrowing.
      absolute(union);
    };

    expect(check).toBeTypeOf("function");
  });

  it("keys a fallback URL by requested locale and reads the context on each call", () => {
    const endpoint: Endpoint<
      { id: string },
      undefined,
      undefined,
      string,
      "query",
      "get",
      true,
      "localized",
      "fr" | "fr_CA"
    > = {
      name: "localized",
      variables: ["id"],
      localized: true,
      routes:
        cases.find((item) => item.endpoint.localized)?.endpoint.routes ?? {},
      kind: "query",
      method: "get",
    };

    let locale = "en";

    const { route } = createRouter(() => ({
      ...context,
      routing: { ...context.routing, parameters: { _locale: locale } },
    }));

    const params = { id: "42" };
    expect(route(endpoint, params).locale).toBe("en");
    locale = "fr";
    const french = route(endpoint, params);

    const canadian = route(endpoint, params, {
      locale: "fr_CA",
      fragment: "top",
    });

    expect(queryPrefix(endpoint)).toStrictEqual(["liaison", "localized"]);
    expect(query(french).key).toStrictEqual([
      ...queryPrefix(endpoint),
      "fr",
      french.url,
    ]);
    expect(query(canadian).key).toStrictEqual([
      ...queryPrefix(endpoint),
      "fr_CA",
      french.url,
    ]);
  });
});
