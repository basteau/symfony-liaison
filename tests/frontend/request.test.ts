import { afterEach, describe, expect, it, vi } from "vitest";

import { request } from "../../frontend/runtime/inertia.js";

const answer = (status: number, responseText: string) => {
  class FakeRequest {
    status = status;
    responseText = responseText;
    upload = {};
    onload?: () => void;
    open = vi.fn<() => void>();
    getAllResponseHeaders = vi.fn<() => string>(() => "");
    setRequestHeader = vi.fn<() => void>();
    send = () => this.onload?.();
  }

  vi.stubGlobal("XMLHttpRequest", FakeRequest);
  vi.stubGlobal("window", { location: new URL("https://example.test/") });
  vi.stubGlobal("document", { cookie: "" });

  return request({ method: "get", url: "https://example.test/data" });
};

describe("typed JSON reads", () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("returns null for the empty 204 that Liaison sends for a null result", async () => {
    await expect(answer(204, "")).resolves.toBeNull();
  });

  it("returns falsy JSON as is and refuses a 200 without JSON", async () => {
    await expect(answer(200, "0")).resolves.toBe(0);
    await expect(answer(200, "")).rejects.toThrow(SyntaxError);
  });
});
