# Migration execution record

Starting revision: `5c7af05`. Git metadata is stored in `.liaison-git`; use
`git --git-dir=.liaison-git --work-tree=.` in this checkout.

## Step 1: baseline (14 December 2026)

- `pnpm run generate`: passes.
- `pnpm run check`: Vue build, formatting, typecheck and all 17 runtime tests pass.
  PHP formatting stops the combined command: 31 existing files need formatting
  with installed Mago 1.59.0. Separate lint reports 13 errors; analysis reports
  120 errors. These are baseline failures, not migration regressions.
- Separate PHPUnit runs: bundle 29 tests / 128 assertions; fixture 9 tests /
  106 assertions pass, including Twig login and unrelated API handling.
- `pnpm run test:browser`: client/SSR builds and concurrent-render test pass;
  journey initially blocked by missing Playwright Chromium v1259. Browser installation
  is in progress; the journey will be rerun before the baseline gate is closed.
- The existing layout and project pages remain the build probe. A development-only
  invokable route contains `liaison-unused-route-marker` to detect eager route data.
- Baseline build entrypoint: 2,217 bytes plus 253,812 bytes of statically preloaded
  shared JS (256,029 bytes total, uncompressed). The unused marker is retained.

Remaining baseline measurements: cold development requests and no-op generation writes.
