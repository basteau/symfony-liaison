/* oxlint-disable vitest/max-expects -- Verify the full journey in one browser session and compare both simultaneous renders. */
import { spawn } from "node:child_process";
import { once } from "node:events";

import { chromium } from "playwright";
import { afterAll, beforeAll, describe, expect, it, vi } from "vitest";

const origin = "http://127.0.0.1:8137";
const renderer = "http://127.0.0.1:13714";

const ready = (url: string) =>
  vi.waitFor(
    async () => {
      const response = await fetch(url);

      if (!response.ok) {
        throw new Error(`Startup failed for ${url} (HTTP ${response.status})`);
      }
    },
    { timeout: 15_000 }
  );

const render = async (locale: string, name: string) => {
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
  let node: ReturnType<typeof spawn>;

  beforeAll(async () => {
    node = spawn(process.execPath, ["var/ssr/ssr.js"], {
      env: {
        ...process.env,
        LIAISON_SSR_HOST: "127.0.0.1",
        LIAISON_SSR_PORT: "13714",
      },
      stdio: "inherit",
    });
    await ready(`${renderer}/health`);
  }, 20_000);

  afterAll(() => {
    node.kill();
  });

  it("isolates concurrent renders by user and locale", async () => {
    const [english, french] = await Promise.all([
      render("en", "Orchard"),
      render("fr", "Verger"),
    ]);

    expect(english).toMatch(/Hello, Orchard!.*1 project<\/span>/su);
    expect(english).not.toContain("Verger");
    expect(english).toContain('href="http://en.example.test:8080/en/projects"');
    expect(french).toMatch(/Bonjour, Verger !.*1 projet<\/span>/su);
    expect(french).not.toContain("Orchard");
    expect(french).toContain('href="https://fr.example.test:8443/fr/projects"');
  });

  it("login, persistent layout, validation, JSON, SSR and CSR recovery", async ({
    onTestFinished,
  }) => {
    const php = spawn("php", ["-S", "127.0.0.1:8137", "-t", "public"], {
      env: {
        ...process.env,
        APP_ENV: "browser",
        LIAISON_SSR: "1",
        LIAISON_SSR_URL: renderer,
      },
      stdio: "inherit",
    });

    onTestFinished(() => {
      php.kill();
    });
    await ready(`${origin}/login`);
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
    const name = page.getByLabel("Project name");
    await name.fill("");
    await page.getByRole("button", { name: "Save" }).click();
    await page.getByText("Enter a project name.").waitFor();
    await page.locator('input#name[aria-invalid="true"]').waitFor();
    const title = `Test project ${Date.now()}`;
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
    // An earlier run may have stored a cover, so wait for this save to clear the input.
    await expect.poll(() => cover.inputValue()).toBe("");
    await page.locator("img.cover").waitFor();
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
    const previous = await compact.isChecked();
    await compact.click();
    await page.getByRole("button", { name: "Save" }).click();
    await page.getByText("Saved", { exact: true }).waitFor();
    await page.reload();
    await expect(compact.isChecked()).resolves.toBe(!previous);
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
    const stopped = once(node, "exit");
    node.kill();
    await stopped;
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
});
