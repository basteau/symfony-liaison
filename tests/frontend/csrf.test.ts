import { http } from "@inertiajs/core";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { signWrites } from "../../frontend/runtime/csrf.js";

const send = async (method: "get" | "post", url: string) => {
  const headers = new Map<string, string>();

  class FakeRequest {
    status = 200;
    responseText = "";
    upload = {};
    onload?: () => void;
    open = vi.fn<() => void>();
    getAllResponseHeaders = vi.fn<() => string>(() => "");
    setRequestHeader = headers.set.bind(headers);
    send = () => this.onload?.();
  }

  vi.stubGlobal("XMLHttpRequest", FakeRequest);
  await http.getClient().request({ method, url });

  return headers;
};

describe("signed writes", () => {
  const marker = { content: "session-token" };

  beforeEach(() => {
    vi.stubGlobal("window", {
      location: new URL("https://example.test/portal/projects?tab=2#top"),
    });
    vi.stubGlobal("document", {
      baseURI: "https://example.test/portal/",
      cookie: "",
      querySelector: () => marker,
    });
  });

  afterEach(() => {
    marker.content = "session-token";
    vi.unstubAllGlobals();
  });

  it("identifies every same-origin write and nothing else", async ({
    onTestFinished,
  }) => {
    onTestFinished(signWrites());

    const write = await send("post", "https://example.test/save");
    expect(write.get("X-CSRF-Token")).toBe("session-token");
    expect(write.get("X-Liaison-Page")).toBe("/portal/projects?tab=2");

    const read = await send("get", "/search");
    expect(read.has("X-CSRF-Token")).toBeFalsy();
    const foreign = await send("post", "https://other.test/save");
    expect(foreign.has("X-CSRF-Token")).toBeFalsy();
    expect(foreign.has("X-Liaison-Page")).toBeFalsy();
  });

  it("explains a custom shell without the marker", () => {
    marker.content = "";
    expect(signWrites).toThrow("liaison-csrf");
  });
});
