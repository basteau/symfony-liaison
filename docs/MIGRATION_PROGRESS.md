# Migration execution record

Starting revision: `5c7af05`.

## Step 1: baseline (14 December 2026)

- `pnpm run generate`: passes.
- `pnpm run check`: Vue build, formatting, typecheck and all 17 runtime tests pass.
  PHP formatting stops the combined command: 31 existing files need formatting
  with installed Mago 1.59.0. Separate lint reports 13 errors; analysis reports
  120 errors. These are baseline failures, not migration regressions.
- Separate PHPUnit runs: bundle 29 tests / 128 assertions; fixture 9 tests /
  106 assertions pass, including Twig login and unrelated API handling.
- `pnpm run test:browser`: client/SSR builds and concurrent-render test pass;
  journey initially blocked by missing Playwright Chromium v1259. After installing
  Chromium, both browser tests pass (including rename, JSON, hydration and fallback).
- The existing layout and project pages remain the build probe. A development-only
  invokable route contains `liaison-unused-route-marker` to detect eager route data.
- Baseline build entrypoint: 2,217 bytes plus 253,812 bytes of statically preloaded
  shared JS (256,029 bytes total, uncompressed). The unused marker is retained.

- Cold development login → Index: 27 script/style requests, measured by
  `cd fixtures/app && node tests/dev-probe.mjs`. Includes the full route table and
  the legacy API module. No second application is used.
- Repeated `pnpm generate`: no Liaison-owned files rewritten; UX warmup rewrites
  2 route files and 8 translation files. This is the existing upstream behavior.

## Step 2: importable modules

Discovery reads the final collection once. Method modules and legacy output use
that metadata. DTO modules preserve namespaces, input/output distinctions and
relative type imports. Fixture `defineProps` now imports those DTOs through the
wildcard package import; `vue-tsc` passes without a Vite server.

The generator writes a sorted ownership manifest, skips unchanged files and
prunes only previously owned paths. It refuses symlinks before writing. PHPUnit
passes 34 tests / 145 assertions, including route rename stability, explicit
route selection, invokables, withheld routes, unsupported verbs, incompatible
localized signatures, official UX dump parity, no-op writes and safe pruning.

Review added same-name and recursive DTOs, inherited controllers, write failures,
case-only file renames, incompatible signatures and invalid export coverage.
The generator and request listener use the same mapped input discovery.


## Step 3: endpoint routing

Navigation uses method imports and native Inertia components. `useRouter` captures
request context once; Symfony sends scheme, host and ports with locale/base URL.
The runtime selects only declared variables and translates public query/fragment/
locale options at the UX Router boundary. All six PHP-generated URL parity cases
pass, including encoded values, keyed queries, real query/fragment variables,
hosts/ports, defaults, locale fallback and base paths. Independent origin contexts
remain isolated. Negative TypeScript cases and the browser journey pass.

## Step 4: forms, reactive reads and intentional writes

The fixture now uses bound `useForm`, automatic `useQuery` search and explicit
`useMutation` preferences, with separate saved and editable preference state.
The shared JSON transport uses Inertia's configured HTTP client directly. Reads
use request identity plus abort signals; writes refuse overlap and survive unmount.

Vue build/lint/typecheck and 32 runtime tests pass. Tests cover SSR idleness,
enabled-before-input evaluation, debounce/refetch deduplication, ignored aborts,
stale validation/finally state, null/empty/malformed JSON, retry, unmount, overlapping
writes, double-submit cleanup, seeded optional form dirty/data state, and inline
versus global form failure callbacks. The expanded browser journey passes automatic
search, one-character validation, clearing, failed search/retry, rename/redirect/flash,
preferences, hydration, concurrent SSR and fallback.

## Step 5: cutover and release verification

The installer, starter, recipe and fixture use the new imports. The installer
upgrades recognized legacy defaults and reports conflicts for custom mappings.
The root API does not import controllers. Generation no longer warms a full UX
route table. The [README](../README.md) covers a first page, application layout,
request helpers, upgrades and rollback. The checkout uses the standard `.git`
directory and normal worktree discovery.

| Fixture measurement | Before | After |
| --- | ---: | ---: |
| Eager JS, uncompressed files on disk | 256,029 B | 255,133 B |
| Cold Vite script/style requests, login → Index | 27 | 36 |
| Liaison files rewritten by a repeated `pnpm generate` | 0 | 0 |
| UX files rewritten by the same command | 10 | 8 |

The production measurement sums the app entry and its static preloads in
`public/build/entrypoints.json` (2,371 + 252,762 bytes after migration). The
[graph check](../fixtures/app/tests/verify-graph.ts) sees 255,180 bytes before
Vite finishes writing. It verifies the layout, Show and Index independently,
including removal of the unused marker and lazy pages and translation catalogs.
Vite dev serves individual modules, including the controller’s re-exports, so
the cold development request count increased. UX Translator still regenerates
its eight files. These measurements describe the fixture, not a size guarantee.

PHP formatting, lint, analysis and both PHPUnit suites now pass with the original
Mago settings (40 bundle tests / 171 assertions; 9 fixture tests / 132 assertions).
For the release gate, run `pnpm run release:check` against committed package and
fixture sources. The isolated checks inspect both artifacts, build and typecheck
a consumer, repeat installation with a non-App Catalog namespace and split UI
roots, and warm the production cache without dev dependencies. The [workflow](../.github/workflows/verify.yml)
adds browser runs for Symfony 7.4 and 8.x on Node 24.15 and 26. A local package
run does not constitute a hosted CI result.
