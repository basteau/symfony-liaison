/* oxlint-disable vitest/max-expects -- Verify the full journey in one browser session. */
import { chromium } from "playwright";
import { describe, expect, it } from "vitest";

import { startBackend } from "./backend";

const render = async (renderer: string, locale: string, name: string) => {
  const response = await fetch(`${renderer}/render`, {
    method: "POST",
    body: JSON.stringify({
      component: "Projects/Index",
      url: "/projects",
      version: "x",
      deadline: Date.now() + 5000,
      props: {
        errors: {},
        viewer: name,
        compact: false,
        projects: [{ id: "42", name }],
        liaison: {
          locale,
          baseUrl: `/${locale}`,
          host: `${locale}.example.test`,
          scheme: "http",
          httpPort: 8080,
          httpsPort: 443,
        },
      },
    }),
  });

  const result: { body: string; head: string[] } = await response.json();

  return result.head.join("") + result.body.replaceAll(/<!--.*?-->/gu, "");
};

describe.each(["react", "svelte"])("%s", (framework) => {
  it("isolates 12 concurrent renders", async ({ onTestFinished }) => {
    const { renderer } = await startBackend(onTestFinished, framework);

    const pages = await Promise.all(
      Array.from({ length: 12 }, (_, i) =>
        render(renderer, i % 2 ? "fr" : "en", `User${i}x`)
      )
    );

    for (const [i, html] of pages.entries()) {
      const locale = i % 2 ? "fr" : "en";
      expect(html).toContain(`${i % 2 ? "Bonjour" : "Hello"}, User${i}x`);
      expect(html).toContain(
        `href="http://${locale}.example.test:8080/${locale}/projects"`
      );
      expect(html).toContain(`href="/${locale}/projects/42"`);
      expect(
        [...html.matchAll(/User\d+x/gu)].every(([m]) => m === `User${i}x`)
      ).toBeTruthy();
    }
  }, 30_000);

  it("renders, hydrates, validates, uploads and saves", async ({
    onTestFinished,
  }) => {
    const { origin, stopRenderer } = await startBackend(
      onTestFinished,
      framework
    );

    const browser = await chromium.launch();
    onTestFinished(() => browser.close());
    const page = await browser.newPage({ baseURL: origin });
    const problems: string[] = [];
    page.on("pageerror", (e) => problems.push(e.message));
    page.on("console", (e) => {
      if (e.type() === "warning" || /hydrat/iu.test(e.text())) {
        problems.push(e.text());
      }
    });
    await page.goto("/login");
    await page.getByLabel("Username").fill("alice");
    await page.getByLabel("Password").fill("demo");
    await page.getByRole("button", { name: "Sign in" }).click();
    await page.waitForURL("**/projects");
    await page
      .locator("#app[data-server-rendered]")
      .waitFor({ state: "attached" });
    await page.getByText("Hello, alice!").waitFor();
    await expect(page.title()).resolves.toBe("Projects");
    await page.locator("input[type=checkbox]:enabled").waitFor();
    // Persistent layout state survives navigation.
    await page.locator("#clicks").click();
    await page.getByRole("link", { name: "Orchard" }).click();
    await page.waitForURL("**/projects/42");
    await page.locator(".activity").getByText("Created project 42").waitFor();
    await expect(page.locator("#clicks").textContent()).resolves.toBe("1");
    const name = page.getByLabel("Project name");
    const save = page.getByRole("button", { name: "Save" });
    // The browser itself refuses an empty field, but Symfony also trims it.
    await expect(name.getAttribute("maxlength")).resolves.toBe("120");
    await name.fill(" ");

    const [live] = await Promise.all([
      page.waitForResponse("**/rename"),
      name.press("Tab"),
    ]);

    expect(live.request().headers().precognition).toBe("true");
    expect(live.status()).toBe(422);
    await page.getByRole("alert").getByText("Enter a project name.").waitFor();

    const [redirect] = await Promise.all([
      page.waitForResponse("**/rename"),
      save.click(),
    ]);

    expect(redirect.status()).toBe(303);
    await page.getByRole("alert").getByText("Enter a project name.").waitFor();
    await name.fill("Maple");
    await save.click();
    await page.getByRole("heading", { name: "Maple" }).waitFor();
    await page.getByText("Saved", { exact: true }).waitFor();
    const cover = page.getByLabel("Cover image");
    await cover.setInputFiles({
      name: "a.png",
      mimeType: "image/png",
      buffer: Buffer.from("text"),
    });
    await save.click();
    await expect
      .poll(() => cover.locator("~ [role=alert]").textContent())
      .toBeTruthy();
    await cover.setInputFiles({
      name: "p.gif",
      mimeType: "image/gif",
      buffer: Buffer.from("R0lGODlhAQABAAAAACwAAAAAAQABAAACAkQBADs=", "base64"),
    });
    await save.click();
    await page.locator("img.cover").waitFor({ state: "attached" });
    // JSON validation, then a successful save.
    await page.getByRole("link", { name: "Projects" }).click();
    await page.waitForURL("**/projects");
    await page.getByLabel("Compact view").click();
    await page.route(
      "**/data/preferences",
      (r) => r.continue({ postData: '{"compact":"no"}' }),
      { times: 1 }
    );
    await save.click();
    await expect
      .poll(() => page.locator("#compact-error").textContent())
      .toBeTruthy();
    await save.click();
    await page.getByText("Saved", { exact: true }).waitFor();
    await page.reload();
    await page.locator("input[type=checkbox]:enabled").waitFor();
    await expect(
      page.getByLabel("Compact view").isChecked()
    ).resolves.toBeTruthy();
    // A locale change loads a new document with its own catalog.
    await page.setExtraHTTPHeaders({ "Accept-Language": "fr" });
    await page.getByRole("link", { name: "About" }).click();
    await page.getByRole("heading", { name: "À propos" }).waitFor();
    await page.setExtraHTTPHeaders({ "Accept-Language": "en" });
    // The page still works when the renderer is gone.
    await stopRenderer();
    const fallback = await page.goto("/projects/42");
    await expect(fallback?.text()).resolves.not.toContain(
      "data-server-rendered"
    );
    await page.getByRole("heading", { name: "Maple" }).waitFor();
    const missing = await page.goto("/projects/unknown");
    expect(missing?.status()).toBe(404);
    expect(problems).toStrictEqual([]);
  }, 60_000);
});
