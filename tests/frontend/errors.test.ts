import { afterEach, describe, expect, it, vi } from "vitest";

import { reportHiddenErrors } from "../../frontend/runtime/errors.js";

describe("errors without a control", () => {
  afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  });

  it("names only the fields that the form neither sent nor shows", () => {
    const warn = vi.spyOn(console, "warn").mockReturnValue(undefined);

    const page = Object.assign(new EventTarget(), {
      // An unchecked checkbox and an empty group of checkboxes send nothing.
      querySelector: (selector: string) =>
        /"(?:terms|tags\[\])"/u.test(selector) ? {} : null,
    });

    vi.stubGlobal("window", {});
    vi.stubGlobal("CSS", { escape: (name: string) => name });
    vi.stubGlobal("document", page);

    const fire = <Detail>(event: string, detail: Detail) =>
      page.dispatchEvent(new CustomEvent(`inertia:${event}`, { detail }));

    reportHiddenErrors();

    const visit = {
      id: "1",
      method: "post",
      data: { name: "", members: [{ email: "" }] },
    };

    fire("start", { visit });
    fire("error", {
      visitId: "1",
      errors: {
        _form: "Refused.",
        name: "Enter a name.",
        terms: "Accept the terms.",
        tags: "Choose a tag.",
        "members.0.email": "Enter an address.",
        "members.0.role": "Choose a role.",
        owner: "Choose an owner.",
      },
    });
    fire("finish", { visit });
    fire("error", { visitId: "1", errors: { owner: "Choose an owner." } });

    expect(warn.mock.calls.flat()).toStrictEqual([
      expect.stringContaining(
        '"members.0.role", but the form has no control for it: Choose a role.'
      ),
      expect.stringContaining('"owner"'),
    ]);
  });
});
