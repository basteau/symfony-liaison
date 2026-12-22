# Contributing

The repository holds the starter (`liaison/` and `frontend/`), its tests and a demo app in `fixtures/app/`.

## Run the demo

You need PHP 8.5 with Intl, PDO SQLite and ZIP, Composer 2, Node.js 24.15+ or 26+, and pnpm 12. `devenv shell` provides all of them.

```sh
pnpm install --frozen-lockfile
pnpm run setup
pnpm run build
pnpm run serve
```

Open [http://127.0.0.1:8000/login](http://127.0.0.1:8000/login). Sign in as `alice` to edit or `viewer` to read. Both use the password `demo`. For hot reload, run `pnpm run dev` in a second terminal.

## Check a change

| Command | What it covers |
| --- | --- |
| `pnpm run fix` | Formats PHP, TypeScript and Vue |
| `pnpm run check` | Lint, types, unit tests and the demo's HTTP tests |
| `pnpm run test:browser` | The demo in Chromium, with server rendering |
| `pnpm run test:copy` | The getting-started steps in a new Symfony app |
| `pnpm run release:check` | All of the above except `fix` |

The browser test needs ports 8137 and 13714, and Chromium: `pnpm --dir fixtures/app exec playwright install chromium`.

`test:copy` runs the PHP and Vue code blocks in `docs/getting-started.md`, so edit those with care. It only copies files that Git tracks.

## Release a version

Add an entry to `CHANGELOG.md`, run `pnpm run release:check`, and tag the commit, for example `v0.2.0`. Apps compare tags to update their copy.
