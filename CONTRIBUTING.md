# Contributing

`liaison/` contains the Symfony bundle, PHPStan collectors and templates. `frontend/` holds the installer scaffold and runtime sources. Edit those sources, not generated output in the consumer fixture (`fixtures/app/`).

## Commit messages

Prefix a conventional commit with one emoji and a space: `✨ feat(forms): bind validation errors to the submitted form`. Use an imperative summary, omit the scope if it adds nothing, and put `!` before the colon for a breaking change.

Use `✨ feat`, `🐛 fix`, `♻️ refactor`, `⚡ perf`, `🧪 test`, `📝 docs`, `🎨 style`, `📦 build`, `👷 ci` or `🔧 chore`. Tools that parse conventional commits should strip the emoji prefix first.

## Run the demo

Use PHP 8.5 with Intl, PDO SQLite and ZIP, Composer 2, Node.js 24.15.x or newer on the 24 branch (or 26+), and pnpm 12. See `devenv.nix` for the development environment.

Run `pnpm run setup` from the repository root after cloning or when lockfiles change. It installs the workspace dependencies and both composer projects. You can run focused tests immediately.

Run `pnpm run serve` and `pnpm run dev` in separate terminals for hot reload. For static assets, run `pnpm run build && pnpm run serve` instead.

Open [the demo login](http://127.0.0.1:8000/login) and check that the projects page loads. Use `alice` to edit or `viewer` to read; the demo password is `demo`.

## Check changes

Run `pnpm run lint` while editing and `pnpm run check` before pushing. The full check runs formatting and static checks first, builds once, then runs the PHP and Vue suites in parallel. Use `pnpm run fix` to apply formatting and frontend fixes.

For a shorter loop, run just the affected tests. Omit the filter or filename to run the whole suite.

```sh
pnpm run test:php --filter WireTypesTest
pnpm run test:http --filter CsrfTest
pnpm run test:vue translations.test.ts
```

PHPUnit runs previous failures first and rejects filters that match no tests. To stop at the first failure, append `--stop-on-failure` for PHP or `--bail=1` for Vitest. Vue tests use the current generated files: run `pnpm run generate` after changing contracts or runtime sources, or use `pnpm run check:vue` to rebuild and typecheck. `pnpm run check:php` needs no frontend build. For detailed diagnostics run `vendor/bin/mago lint` or `vendor/bin/mago analyze` directly.

For browser journeys, install Chromium once with `pnpm --dir fixtures/app exec playwright install --only-shell chromium`, then run `pnpm run test:browser`. Use disposable fixture data, never a shared application database.

Before release, run `pnpm run release:check` for the workspace, browser journeys and fresh Symfony 7.4 and 8.2 consumers. Then run the [generation benchmark](scripts/benchmark.md) on an idle Linux machine.

For generator changes, test actual emitted imports and Vue components, including examples that should fail type checking. For installer changes, check a fresh consumer and an existing frontend, including a second install. Keep the [setup steps](docs/getting-started.md) and [changelog](CHANGELOG.md) current.
