# Contributing

## Make a change

You need PHP 8.4 or newer with Intl, PDO SQLite and ZIP, composer 2, node.js 24.15.x or newer on the 24 branch (or 26+), and pnpm 12. `devenv.nix` describes the same environment.

```sh
git clone https://github.com/basteau/symfony-liaison.git && cd symfony-liaison
pnpm run setup
git switch -c fix-prop-message
pnpm run test:php --filter PageContractsTest
pnpm run fix
pnpm run check
git add -A && git commit -m "fix(generator): name the prop that phpstan can't resolve"
```

Without write access, fork the repository first. Push the branch and open one pull request per change against `main`. Add a test for changed behavior, and update the page in `docs/` that describes it. Leave the changelog to the release.

CI runs `pnpm run check`, the guides and the browser tests. It also tests the lowest PHP version and four fresh installs.

## Find the right file

Edit these sources, never generated output:

| You want to change | Edit | Test |
| --- | --- | --- |
| How phpstan reads `render()` and props | `liaison/phpstan/` | `tests/Generation/PageContractsTest.php` |
| Generated types, endpoints and fields | `liaison/src/Generation/`, starting at `ContractGenerator.php` | `tests/Generation/` |
| What happens during a request | `liaison/src/Runtime/`, `liaison/src/Liaison.php` | `tests/Runtime/`, `fixtures/app/tests/` |
| Code in the browser, or the vite plugin | `frontend/runtime/`. It must not import a UI framework. | `tests/frontend/` |
| Types of inertia's own functions | `frontend/inertia/`, without added behavior | `fixtures/app/*/contract.ts*` |
| What `liaison:install` writes | `frontend/vue/`, `frontend/react/`, `frontend/svelte/`, `liaison/src/InstallCommand.php` | `tests/InstallCommandTest.php` |
| The guides | `docs/` | `pnpm run test:guides` |

[How liaison works](docs/how-it-works.md) explains how these parts fit together.

`fixtures/app/` is the example app and test consumer. It serves one symfony app with three frontends. The default environment uses vue in `frontend/`. `APP_ENV=react` and `APP_ENV=svelte` use `react/` and `svelte/`.

## Commit messages

Write a [conventional commit](https://www.conventionalcommits.org) with an imperative summary: `feat(forms): bind validation errors to the submitted form`. Omit the scope if it adds nothing, and put `!` before the colon for a breaking change.

## Documentation

Give each page one [diataxis](https://diataxis.fr) type:

- **Tutorial:** `docs/getting-started.md`
- **Explanation:** `docs/how-it-works.md`
- **Reference:** `docs/reference.md` and `docs/troubleshooting.md`
- **How-to guides:** every other page in `docs/`

List every page in `docs/README.md` with the question it answers. On a page, put the common case first, and end a how-to with its next steps.

Keep each fact on one page and link to it from the others. Check it against the source. Describe the current version only.

Start a complete example with a comment that names its file, such as `// src/Projects.php`. `pnpm run test:guides` puts these examples, and those in the README, in a fresh symfony app, checks their types and runs their tests. A PHP example without `<?php` adds or replaces one method. It only checks the types of the react and svelte pages. Run these examples yourself: those that don't name their file, and those in the security and deployment guides.

For style, follow [docster](https://github.com/atinux/docster/blob/main/SKILL.md) and [technical-writing](https://github.com/cursor/plugins/blob/main/pstack/skills/technical-writing/SKILL.md). Write tool names in lowercase in prose, except where a capital starts a sentence. The rules in this repository win where they conflict.

The composer package contains `docs/` and the example app, but not `CONTRIBUTING.md`, `scripts/` or `tests/`. A test checks that every relative link resolves inside the package.

## Run the demo

Run `pnpm run setup` again when a lockfile changes.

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

The type check uses the files that were generated last. After you change contracts or runtime sources, run `pnpm run check:frontend`. `pnpm run check:php` needs no frontend build.

Some changes need more:

- **Browser behavior:** install chromium once with `pnpm --dir fixtures/app exec playwright install --only-shell chromium`, then run `pnpm run test:browser`. Use disposable data, never a shared database.
- **Generator:** test the emitted imports and page components in each framework, including examples that must fail the type check.
- **Installer:** check a fresh app, an app that already has a frontend, and a second install.

## Release

1. Run `pnpm run release:check`. It runs the full check, the browser tests, the guides and fresh installs on symfony 7.4 and 8.2 in all three frameworks.
2. Run the [generation benchmark](scripts/benchmark.md) with `--enforce-gates` on an idle linux machine.
3. If the docs or the installer changed, give the [README prompt](README.md#add-it-with-a-coding-agent) to an agent in a fresh symfony app. Check the page and its form in a browser.
4. Update the [changelog](CHANGELOG.md), push, and wait for CI.
5. Tag the commit that CI tested, and publish its changelog entry as release notes:

   ```sh
   git tag -a v1.2.3 -m "Liaison 1.2.3" && git push origin v1.2.3
   gh release create v1.2.3 --title "Liaison 1.2.3" --notes-file notes.md
   ```
