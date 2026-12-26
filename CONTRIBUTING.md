# Contributing

`liaison/` contains the Symfony bundle, PHPStan collectors and templates. `frontend/runtime/` holds the runtime sources, which must not import a UI framework. `frontend/inertia/` gives each adapter's own functions stricter types and adds no behavior. `frontend/vue/`, `frontend/react/` and `frontend/svelte/` are the installer starters. The fixture has a copy of each starter's `Field`, so change both. Edit those sources, not generated output in the consumer fixture (`fixtures/app/`). The fixture serves one Symfony app with three frontends: the default environment uses Vue in `frontend/`, and `APP_ENV=react` and `APP_ENV=svelte` use `react/` and `svelte/`.

## Commit messages

Prefix a conventional commit with one emoji and a space: `✨ feat(forms): bind validation errors to the submitted form`. Use an imperative summary, omit the scope if it adds nothing, and put `!` before the colon for a breaking change.

Use `✨ feat`, `🐛 fix`, `♻️ refactor`, `⚡ perf`, `🧪 test`, `📝 docs`, `🎨 style`, `📦 build`, `👷 ci` or `🔧 chore`. Tools that parse conventional commits should strip the emoji prefix first.

## Documentation

Follow [docster](https://github.com/atinux/docster/blob/main/SKILL.md) when you write docs. The rules in this repository win where the two conflict.

## Run the demo

Use PHP 8.5 with Intl, PDO SQLite and ZIP, Composer 2, Node.js 24.15.x or newer on the 24 branch (or 26+), and pnpm 12. See `devenv.nix` for the development environment.

Run `pnpm run setup` from the repository root after cloning or when lockfiles change. It installs the workspace dependencies and both composer projects. You can run focused tests immediately.

Run `pnpm run serve` and `pnpm run dev` in separate terminals for hot reload. For static assets, run `pnpm run build && pnpm run serve` instead.

Open [the demo login](http://127.0.0.1:8000/login) and check that the projects page loads. Use `alice` to edit or `viewer` to read; the demo password is `demo`.

## Check changes

Run `pnpm run lint` while editing and `pnpm run check` before pushing. The full check runs formatting and static checks first, builds all three frontends once, then runs the PHP and frontend suites in parallel. Use `pnpm run fix` to apply formatting and frontend fixes.

For a shorter loop, run just the affected tests. Omit the filter or filename to run the whole suite.

```sh
pnpm run test:php --filter WireTypesTest
pnpm run test:http --filter CsrfTest
pnpm run test:frontend translations.test.ts
```

PHPUnit runs previous failures first and rejects filters that match no tests. To stop at the first failure, append `--stop-on-failure` for PHP or `--bail=1` for Vitest. Frontend tests use the current generated files: use `pnpm run check:frontend` to rebuild and typecheck all three frontends after changing contracts or runtime sources. `pnpm run check:php` needs no frontend build. For detailed diagnostics run `vendor/bin/mago lint` or `vendor/bin/mago analyze` directly.

For browser journeys, install Chromium once with `pnpm --dir fixtures/app exec playwright install --only-shell chromium`, then run `pnpm run test:browser`. Use disposable fixture data, never a shared application database.

Before release, run `pnpm run release:check` for the workspace, browser journeys and fresh Symfony 7.4 and 8.2 consumers in all three frameworks. `pnpm run test:copy 8.2 web react` runs one of them. Then run the [generation benchmark](scripts/benchmark.md) on an idle Linux machine.

If the release changes the docs or the installer, also give the [README prompt](README.md#add-it-with-a-coding-agent) to an agent in a fresh Symfony app. Then check the page and its form in a browser.

For generator changes, test actual emitted imports and page components in each framework, including examples that should fail type checking. For installer changes, check a fresh consumer and an existing frontend, including a second install. Keep the [setup steps](docs/getting-started.md) and [changelog](CHANGELOG.md) current.
