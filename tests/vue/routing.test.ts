import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";

import { describe, expect, it } from "vitest";

import type { Endpoint } from "../../liaison/frontend/runtime/endpoint.js";
import { bindRouter } from "../../liaison/frontend/runtime/routing.js";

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
      const router = bindRouter(context);
      expect(
        router.path(endpoint, { ...params, ignored: "must not leak" }, options)
      ).toBe(path);
      expect(router.url(endpoint, params, options)).toBe(url);
    }
  );

  it("captures independent request origins", () => {
    const first = bindRouter(context);

    const second = bindRouter({
      ...context,
      routing: { ...context.routing, host: "second.test", httpPort: 9000 },
    });

    const [{ endpoint }] = cases;
    expect(first.url(endpoint, {})).toBe("http://origin.test:8080/sub/items");
    expect(second.url(endpoint, {})).toBe("http://second.test:9000/sub/items");
    expect(first.url(endpoint, {})).toBe("http://origin.test:8080/sub/items");
  });
});
