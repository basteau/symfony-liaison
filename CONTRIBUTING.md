# Contributing

Edit these sources, never generated output:

| Directory | Contents |
| --- | --- |
| `liaison/` | Symfony bundle, phpstan collectors and twig templates |
| `frontend/runtime/` | Runtime sources. They must not import a UI framework. |
| `frontend/inertia/` | Stricter types for each adapter's own functions, without added behavior |
| `frontend/vue/`, `frontend/react/`, `frontend/svelte/` | Starters that the installer copies |
| `fixtures/app/` | Example app and test consumer |

The example app has a copy of each starter's `Field`, so change both. It serves one symfony app with three frontends. The default environment uses vue in `frontend/`. `APP_ENV=react` and `APP_ENV=svelte` use `react/` and `svelte/`.

## Commit messages

Prefix a conventional commit with one emoji and a space: `✨ feat(forms): bind validation errors to the submitted form`. Use an imperative summary, omit the scope if it adds nothing, and put `!` before the colon for a breaking change.

Use `✨ feat`, `🐛 fix`, `♻️ refactor`, `⚡ perf`, `🧪 test`, `📝 docs`, `🎨 style`, `📦 build`, `👷 ci` or `🔧 chore`.

## Documentation

Give each page one [diataxis](https://diataxis.fr) type:

- **Tutorial:** `docs/getting-started.md`
- **Explanation:** `docs/how-it-works.md`
- **Reference:** `docs/reference.md` and `docs/troubleshooting.md`
- **How-to guides:** every other page in `docs/`

List every page in `docs/README.md` with the question it answers. On a page, put the common case first, and end a how-to with its next steps.

Keep each fact on one page and link to it from the others. Check it against the source, and run the examples you change. Describe the current version only.

For style, follow [docster](https://github.com/atinux/docster/blob/main/SKILL.md) and [technical-writing](https://github.com/cursor/plugins/blob/main/pstack/skills/technical-writing/SKILL.md). Write tool names in lowercase in prose, except where a capital starts a sentence. The rules in this repository win where they conflict.

The composer package contains `docs/` and the example app, but not `CONTRIBUTING.md`, `scripts/` or `tests/`. A test checks that every relative link resolves inside the package.

## Run the demo

Use PHP 8.5 with Intl, PDO SQLite and ZIP, composer 2, node.js 24.15.x or newer on the 24 branch (or 26+), and pnpm 12. See `devenv.nix` for the development environment.

Run `pnpm run setup` from the repository root after cloning or when lockfiles change. It installs the workspace dependencies and both composer projects.

Run `pnpm run serve` and `pnpm run dev` in separate terminals for hot reload.

Open [the demo login](http://127.0.0.1:8000/login) and check that the projects page loads. Use `alice` to edit or `viewer` to read. The demo password is `demo`.

## Check changes

Run `pnpm run lint` while you edit and `pnpm run check` before you push. The check lints, builds all three frontends and runs the PHP and frontend tests. `pnpm run fix` applies formatting and automatic fixes.

To run only the affected tests, pass a filter:

```sh
pnpm run test:php --filter WireTypesTest
pnpm run test:http --filter CsrfTest
pnpm run test:frontend translations.test.ts
```

Frontend tests use the files that were generated last. After you change contracts or runtime sources, run `pnpm run check:frontend`. `pnpm run check:php` needs no frontend build.

Some changes need more:

- **Browser behavior:** install chromium once with `pnpm --dir fixtures/app exec playwright install --only-shell chromium`, then run `pnpm run test:browser`. Use disposable data, never a shared database.
- **Generator:** test the emitted imports and page components in each framework, including examples that must fail the type check.
- **Installer:** check a fresh app, an app that already has a frontend, and a second install.

## Release

1. Run `pnpm run release:check`. It runs the full check, the browser tests and fresh installs on symfony 7.4 and 8.2 in all three frameworks.
2. Run the [generation benchmark](scripts/benchmark.md) with `--enforce-gates` on an idle linux machine.
3. If the docs or the installer changed, give the [README prompt](README.md#add-it-with-a-coding-agent) to an agent in a fresh symfony app. Check the page and its form in a browser.
4. Update the [changelog](CHANGELOG.md), push, and wait for CI before you tag.
