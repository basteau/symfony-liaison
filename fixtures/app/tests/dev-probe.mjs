import { spawn } from "node:child_process";

import { chromium } from "playwright";
import { createServer } from "vite";

// Run from fixtures/app after generation. Measures the real layout and Index page.
const vite = await createServer();

const php = spawn("php", ["-S", "127.0.0.1:8138", "-t", "public"], {
  env: { ...process.env, APP_ENV: "dev", LIAISON_SSR: "0" },
  stdio: "ignore",
});

let browser;

try {
  await vite.listen();
  browser = await chromium.launch();
  const page = await browser.newPage({ baseURL: "http://127.0.0.1:8138" });
  await page.goto("/login");
  await page.getByLabel("Username").fill("alice");
  await page.getByLabel("Password").fill("demo");
  const requests = new Set();
  page.on("request", (request) => {
    if (["script", "stylesheet"].includes(request.resourceType())) {
      requests.add(request.url());
    }
  });
  await page.getByRole("button", { name: "Sign in" }).click();
  await page.getByRole("searchbox").waitFor();
  console.log(
    JSON.stringify(
      { requests: requests.size, urls: [...requests].toSorted() },
      null,
      2
    )
  );
} finally {
  await browser?.close();
  php.kill();
  await vite.close();
}
