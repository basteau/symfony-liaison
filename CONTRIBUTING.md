# Contributing

`liaison/` contains the Symfony bundle, PHPStan collectors and templates. `frontend/` holds the installer scaffold and runtime sources. Edit those sources, not generated output in the consumer fixture (`fixtures/app/`).

## Run the demo

Use PHP 8.5 with Intl, PDO SQLite and ZIP, Composer 2, Node.js 24.15.x or newer on the 24 branch (or 26+), and pnpm 12. See `devenv.nix` for the development environment.

```sh
pnpm install --frozen-lockfile
pnpm run setup
pnpm run build
pnpm run serve
```

Open [the demo login](http://127.0.0.1:8000/login). Use `alice` to edit or `viewer` to read; the demo password is `demo`. Run `pnpm run dev` separately for hot reload.

## Check changes

- PHP: `vendor/bin/phpunit` for the package; `pnpm run check:php` also checks formatting, static analysis and fixture HTTP tests.
- Vue: `pnpm run check:vue` builds the fixture and checks lint, types and Vitest tests. `pnpm run check` runs both groups.
- Browser: install Chromium with `pnpm --dir fixtures/app exec playwright install chromium`, then run `pnpm run test:browser`. Use disposable fixture data, never a shared application database.
- Release: run `pnpm run release:check` for the workspace, browser journeys and fresh Symfony 7.4 and 8.2 consumers. Then run the [generation benchmark](scripts/benchmark.md) on an idle Linux machine.

For generator changes, test actual emitted imports and Vue components, including examples that should fail type checking. For installer changes, check a fresh consumer and an existing frontend, including a second install. Keep the [setup steps](docs/getting-started.md) and [changelog](CHANGELOG.md) current.
