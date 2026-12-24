/* oxlint-disable vitest/max-expects -- Verify the full journey in one browser session and compare both simultaneous renders. */
import { chromium } from "playwright";
import { describe, expect, it } from "vitest";

import { startBackend } from "./backend";

const render = async (renderer: string, locale: string, name: string) => {
  const response = await fetch(`${renderer}/render`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      component: "Projects/Index",
      url: "/projects",
      version: "browser",
      props: {
        errors: {},
        liaison: {
          locale,
          baseUrl: `/${locale}`,
          host: `${locale}.example.test`,
          scheme: locale === "fr" ? "https" : "http",
          httpPort: 8080,
          httpsPort: 8443,
        },
        viewer: name,
        compact: false,
        projects: [{ id: "42", name }],
      },
    }),
  });

  const result: { body: string; head: string[] } = await response.json();

  return result.head.join("") + result.body;
};

describe("Mixed Symfony application", () => {
  it("isolates concurrent renders by user and locale", async ({
    onTestFinished,
  }) => {
    const { renderer } = await startBackend(onTestFinished);

    const [english, french] = await Promise.all([
      render(renderer, "en", "Orchard"),
      render(renderer, "fr", "Verger"),
    ]);

    expect(english).toMatch(/Hello, Orchard!.*1 project<\/span>/su);
    expect(english).not.toContain("Verger");
    expect(english).toContain('href="http://en.example.test:8080/en/projects"');
    expect(french).toMatch(/Bonjour, Verger !.*1 projet<\/span>/su);
    expect(french).not.toContain("Orchard");
    expect(french).toContain('href="https://fr.example.test:8443/fr/projects"');
  }, 30_000);

  it("hydrates and navigates behind a proxy that strips a prefix", async ({
    onTestFinished,
  }) => {
    const { origin } = await startBackend(onTestFinished);
    const browser = await chromium.launch();
    onTestFinished(() => browser.close());
    const page = await browser.newPage({ baseURL: origin });
    await page.goto("/login");
    await page.getByLabel("Username").fill("alice");
    await page.getByLabel("Password").fill("demo");
    await page.getByRole("button", { name: "Sign in" }).click();
    await page.waitForURL("**/projects");
    const base = "https://127.0.0.1:8443/team";
    await page.route(`${base}/**`, async (route) => {
      const request = route.request();

      const response = await route.fetch({
        url: request.url().replace(base, origin),
        headers: {
          ...request.headers(),
          "X-Forwarded-Prefix": "/team",
          "X-Forwarded-Proto": "https",
          "X-Forwarded-Port": "8443",
        },
      });

      await route.fulfill({ response });
    });
    const html = await page.goto(`${base}/projects`);
    await expect(html?.text()).resolves.toContain(`href="${base}/projects"`);
    await page.locator("#app[data-server-rendered]").waitFor();

    const visit = page.waitForResponse(
      (response) => response.url() === `${base}/projects/42`
    );

    await page.locator('a[href="/team/projects/42"]').first().click();
    const response = await visit;
    expect(response.headers()["x-inertia"]).toBe("true");
    await page.getByText("Created project 42").waitFor();
  }, 45_000);

  it("login, persistent layout, validation, JSON, SSR and CSR recovery", async ({
    onTestFinished,
  }) => {
    const { origin, stopRenderer } = await startBackend(onTestFinished);
    const browser = await chromium.launch();
    onTestFinished(() => browser.close());
    const page = await browser.newPage({ baseURL: origin });
    const errors: string[] = [];
    const reads: string[] = [];
    page.on("request", (request) => {
      if (request.url().startsWith(`${origin}/data/`)) {
        reads.push(request.url());
      }
    });
    page.on("pageerror", (e) => errors.push(e.message));
    page.on("console", (e) => {
      if (/hydration.*mismatch/iu.test(e.text())) {
        errors.push(e.text());
      }
    });
    await page.goto("/login");
    await page.getByLabel("Username").fill("alice");
    await page.getByLabel("Password").fill("demo");
    await page.getByRole("button", { name: "Sign in" }).click();
    await page.waitForURL("**/projects");
    await page.locator("#app[data-server-rendered]").waitFor();
    await page.getByText("Hello, alice!").waitFor();
    await page.getByText("2 projects", { exact: true }).waitFor();
    await expect(
      page.locator('link[rel="canonical"]').getAttribute("href")
    ).resolves.toBe(`${origin}/projects`);
    const nav = page.locator("[aria-controls=sections]");
    await nav.click();
    await page.locator("#sections").waitFor({ state: "hidden" });
    const first = page.locator('a[href="/projects/42"]').first();
    await first.click();
    await page.waitForURL("**/projects/42");
    await expect(nav.getAttribute("aria-expanded")).resolves.toBe("false");
    await page.getByText("Created project 42").waitFor();
    await expect(
      page.getByRole("heading", { name: "Orchard" }).count()
    ).resolves.toBe(1);
    await expect(page.locator("img.cover").count()).resolves.toBe(0);
    const name = page.getByLabel("Project name");
    await name.fill("");
    await page.getByRole("button", { name: "Save" }).click();
    await page.getByText("Enter a project name.").waitFor();
    await page.locator('input#name[aria-invalid="true"]').waitFor();
    const title = "Test project Maple";
    await name.fill(title);
    await page.getByRole("button", { name: "Save" }).click();
    await page.getByRole("heading", { name: title }).waitFor();
    await page.getByText("Saved", { exact: true }).waitFor();
    const cover = page.getByLabel("Cover image");
    await cover.setInputFiles({
      name: "notes.png",
      mimeType: "image/png",
      buffer: Buffer.from("text"),
    });
    await page.getByRole("button", { name: "Save" }).click();
    await page.locator("input#cover[aria-invalid=true]").waitFor();
    await cover.setInputFiles({
      name: "pixel.gif",
      mimeType: "image/gif",
      buffer: Buffer.from("R0lGODlhAQABAAAAACwAAAAAAQABAAACAkQBADs=", "base64"),
    });
    await page.getByRole("button", { name: "Save" }).click();
    await expect.poll(() => cover.inputValue()).toBe("");
    await page.locator("img.cover").waitFor();
    const image = await page.locator("img.cover").getAttribute("src");
    await page.reload();
    await expect(name.inputValue()).resolves.toBe(title);
    await expect(page.locator("img.cover").getAttribute("src")).resolves.toBe(
      image
    );
    await page.goBack();
    await page.waitForURL("**/projects");
    const search = page.getByRole("searchbox");
    expect(reads).toStrictEqual([]);
    await search.fill("x");
    await page.getByText("Enter a longer search term.").waitFor();
    await search.fill(title);
    await page.locator(".results").getByText(title).waitFor();
    await search.fill("");
    await page.locator(".results").waitFor({ state: "hidden" });
    await page.route("**/data/projects**", (route) =>
      route.fulfill({
        status: 503,
        contentType: "application/json",
        body: '{"error":"temporary"}',
      })
    );
    await search.fill(title);
    await page.getByText("Search failed. Please try again.").waitFor();
    await page.unroute("**/data/projects**");
    await page.getByRole("button", { name: "Try again" }).click();
    await page.locator(".results").getByText(title).waitFor();
    const compact = page.getByLabel("Compact view");
    await expect(compact.isChecked()).resolves.toBeFalsy();
    await compact.click();
    await page.getByRole("button", { name: "Save" }).click();
    await page.getByText("Saved", { exact: true }).waitFor();
    await page.reload();
    await expect(compact.isChecked()).resolves.toBeTruthy();
    const html = await page.goto("/projects/42");
    await expect(html?.text()).resolves.toContain(`>${title}</h1>`);
    await page.getByText("Created project 42").waitFor();
    await page.setExtraHTTPHeaders({ "Accept-Language": "fr" });
    await page.getByRole("link", { name: "About" }).click();
    await page
      .locator('html[lang="fr"] #app:not([data-server-rendered]) h1')
      .waitFor();
    await page.getByRole("heading", { name: "À propos" }).waitFor();
    await page.setExtraHTTPHeaders({ "Accept-Language": "en" });
    await page.getByRole("link", { name: "Projets →" }).click();
    await page.locator('html[lang="en"] h1').waitFor();
    await page.getByRole("heading", { name: "Projects" }).waitFor();
    await stopRenderer();
    const fallback = await page.goto("/projects/42");
    await expect(fallback?.text()).resolves.not.toContain(
      "data-server-rendered"
    );
    await page.getByRole("heading", { name: title }).waitFor();
    const missing = await page.goto("/projects/unknown");
    expect(missing?.status()).toBe(404);
    await page.getByRole("heading", { name: "Page not found" }).waitFor();
    // The form redirects to a Twig page, which loads as a new document.
    await page.getByRole("button", { name: "Sign out" }).click();
    await page.waitForURL("**/login");
    await page.getByRole("heading", { name: "Sign in" }).waitFor();
    expect(errors).toStrictEqual([]);
  }, 75_000);

  it("binds the labelled form to POST rename and corrects invalid input without navigating", async ({
    onTestFinished,
  }) => {
    const { origin } = await startBackend(onTestFinished);
    const browser = await chromium.launch();
    onTestFinished(() => browser.close());
    const page = await browser.newPage({ baseURL: origin });
    await page.goto("/login");
    await page.getByLabel("Username").fill("alice");
    await page.getByLabel("Password").fill("demo");
    await page.getByRole("button", { name: "Sign in" }).click();
    await page.waitForURL("**/projects");
    // A second ID catches accidental binding to the demo project's fixed route.
    await page.goto("/projects/43");
    const name = page.getByLabel("Project name");
    const form = page.locator("form").filter({ has: name });
    await expect(form.getAttribute("action")).resolves.toBe(
      "/projects/43/rename"
    );
    await expect(form.getAttribute("method")).resolves.toBe("post");
    await expect(name.getAttribute("aria-describedby")).resolves.toBe(
      "name-error"
    );
    await expect(name.inputValue()).resolves.toBe("Grove");
    // A document navigation would destroy this marker. form.bind must prevent
    // the native submission synchronously and submit the typed draft instead.
    await page.evaluate(() => {
      document.documentElement.dataset.journey = "bound";
    });
    await name.fill("");

    const invalid = page.waitForRequest(
      (request) => request.url() === `${origin}/projects/43/rename`
    );

    await name.press("Enter");
    const invalidRequest = await invalid;
    expect(invalidRequest.method()).toBe("POST");
    await page.getByText("Enter a project name.", { exact: true }).waitFor();
    await expect(name.getAttribute("aria-invalid")).resolves.toBe("true");
    await expect(name.inputValue()).resolves.toBe("");
    await expect(
      page.getByRole("heading", { name: "Grove" }).count()
    ).resolves.toBe(1);
    await name.fill("Corrected Grove");

    const corrected = page.waitForRequest(
      (request) => request.url() === `${origin}/projects/43/rename`
    );

    await page.getByRole("button", { name: "Save", exact: true }).click();
    const correctedRequest = await corrected;
    expect(correctedRequest.method()).toBe("POST");
    await page.getByRole("heading", { name: "Corrected Grove" }).waitFor();
    await expect(name.getAttribute("aria-invalid")).resolves.toBe("false");
    await expect(page.locator("#name-error").textContent()).resolves.toBe("");
    await expect(
      page.evaluate(() => document.documentElement.dataset.journey)
    ).resolves.toBe("bound");
    await page.reload();
    await expect(name.inputValue()).resolves.toBe("Corrected Grove");
  }, 45_000);

  it("requires login and rejects a viewer's valid rename without persisting it", async ({
    onTestFinished,
  }) => {
    const { origin } = await startBackend(onTestFinished);
    const browser = await chromium.launch();
    onTestFinished(() => browser.close());
    const page = await browser.newPage({ baseURL: origin });
    await page.goto("/projects/42");
    await page.waitForURL("**/login");
    await page.getByLabel("Username").fill("viewer");
    await page.getByLabel("Password").fill("demo");
    await page.getByRole("button", { name: "Sign in" }).click();
    await page.waitForURL("**/projects**");
    await page.goto("/projects/42");
    await page.getByLabel("Project name").fill("Forbidden rename");

    const denied = page.waitForResponse(
      (response) => response.url() === `${origin}/projects/42/rename`
    );

    await page.getByRole("button", { name: "Save", exact: true }).click();
    const deniedResponse = await denied;
    expect(deniedResponse.status()).toBe(403);
    await page
      .getByRole("alert")
      .filter({ hasText: "Changes could not be confirmed." })
      .waitFor();
    await expect(page.getByLabel("Project name").inputValue()).resolves.toBe(
      "Forbidden rename"
    );
    await page.reload();
    await expect(page.getByLabel("Project name").inputValue()).resolves.toBe(
      "Orchard"
    );
  }, 45_000);
});
