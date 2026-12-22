# Integration

Read only the sections you need. Each one covers a setup that differs from [Getting started](getting-started.md). Run commands from the Symfony project root. Setups marked **untested** should work, but nobody has tried them yet.

[Another folder](#use-another-folder) · [Modules](#load-pages-from-modules) · [pnpm workspace](#join-a-pnpm-workspace) · [Existing builds](#keep-an-existing-build) · [Docker](#docker-and-separate-build-stages) · [Routes](#routes-without-attributes) · [CSRF](#csrf-tokens-in-the-session) · [Translations](#translations) · [Server rendering](#server-rendering) · [Deployment](#deployment) · [Updates](#update-your-copy) · [Troubleshooting](#fix-a-broken-setup)

## Use another folder

If `frontend/` is taken, copy it to another name in [step 2](getting-started.md#2-copy-the-starter):

```sh
cp -R ../liaison-starter/liaison .
cp -R ../liaison-starter/frontend web
cp ../liaison-starter/LICENSE ../liaison-starter/CHANGELOG.md liaison/
```

After you register the bundle, set the folder and use `web` in all later commands:

```yaml
# config/packages/liaison.yaml
liaison:
  frontend_dir: web
```

For a nested folder such as `ui/web`, also change the paths back to the project root:

- In `package.json`, set `generate` to `php ../../bin/console liaison:generate`.
- In `vite.config.mts`, set `outputPath: "../../public/liaison"` and `liaison({ projectDir: "../.." })`.

| To change | Edit |
| --- | --- |
| The `App\` namespace | `#liaison/*` under `imports` in `frontend/package.json`, for example `"./generated/Company/Portal/*.ts"` |
| The location of `liaison/` | The Composer mapping. Keep `src/` and `templates/` together. |
| The public asset folder | `outputPath` and `publicPath` in `vite.config.mts`, `.gitignore`, and `liaison.entrypoints_file` |

## Load pages from modules

```yaml
liaison:
  page_dirs: [frontend/pages, 'modules/*/UI/Pages']
  dto_dirs: ['modules/*/UI/View']
```

A `*` matches one folder, and that folder becomes the page prefix. `render('Catalog/Show')` loads `modules/Catalog/UI/Pages/Show.vue`. New modules need no further configuration.

TypeScript and Vite need to know about the folder too:

1. In `frontend/tsconfig.json`, add `../modules/**/*.vue` to `include`. Add `paths` to `compilerOptions`, so modules find the packages and generated files in `frontend/`:

   ```json
   "paths": {
     "vue": ["./node_modules/vue"],
     "@inertiajs/vue3": ["./node_modules/@inertiajs/vue3"],
     "#liaison": ["./generated/liaison.ts"],
     "#liaison/*": ["./generated/App/*.ts"]
   }
   ```

2. Create `modules/tsconfig.json` with `{ "extends": "../frontend/tsconfig.json" }`.
3. In `vite.config.mts`, add `tsconfigPaths: true` to `resolve`, and watch the PHP files with `liaison({ watch: ['src', 'modules', 'config', 'translations'] })`.

## Join a pnpm workspace

If a parent folder has a `pnpm-workspace.yaml`, add `frontend` to its packages. Write the path from the folder that holds that file:

```yaml
packages:
  - my-app/frontend
```

All `pnpm --dir frontend …` commands in these docs stay the same. pnpm keeps one lock file, next to `pnpm-workspace.yaml`, so commit that one.

To keep `frontend/` out of the workspace instead, give it an empty `pnpm-workspace.yaml` of its own.

## Keep an existing build

AssetMapper and Encore keep working, because Liaison has its own template and asset folder. If your root `tsconfig.json` includes all TypeScript files, exclude `frontend/`.

To change the HTML around Vue pages, set `liaison: { template: 'vue.html.twig' }` and extend the default:

```twig
{% extends '@Liaison/app.html.twig' %}
{% block title %}My app{% endblock %}
{% block stylesheets %}{{ parent() }}<link rel="icon" href="/icon.svg">{% endblock %}
```

Without Flex, enable Twig, the serializer and validation yourself (**untested**).

## Docker and separate build stages

These setups are **untested**. If PHP runs in a container that shares the project files, change `generate` in `frontend/package.json`:

```json
"generate": "docker compose exec -T php php bin/console liaison:generate"
```

If PHP and Node.js run in separate build stages, run `php bin/console liaison:generate` in the PHP stage, copy `frontend/generated/` to the Node.js stage, and run `pnpm --dir frontend exec vite build` there.

## Routes without attributes

Set the same flag in YAML. The controller then needs Symfony's `#[AsController]`.

```yaml
liaison_demo:
  path: /liaison-demo
  controller: App\Controller\LiaisonDemoController
  methods: [GET]
  defaults: { _liaison: true }
```

If `controller` is a service ID, add `options: { liaison_controller: 'App\Controller\CatalogController::show' }` so Liaison can read its types. For a closure, or for a route that Vue does not use, set `options: { expose: false }`.

## CSRF tokens in the session

By default, Liaison uses Symfony's same-origin check, separate from your Twig forms. To use session tokens instead, set `liaison: { csrf_id: liaison_form }`, enable Symfony's CSRF protection, and leave that ID out of `stateless_token_ids`.

## Translations

This needs PHP 8.4+ for Symfony UX Translator 3.

```sh
composer require symfony/translation 'symfony/ux-translator:^3.9'
pnpm --dir frontend add '@symfony/ux-translator@^3.9' 'intl-messageformat@^10.5.11'
```

Set `translations: true` under `liaison`. In `config/packages/ux_translator.yaml`, replace the generated settings. Only export messages that everyone may read.

```yaml
ux_translator:
  dump_directory: '%kernel.project_dir%/frontend/generated/translations'
  domains: [messages]
  keys_patterns: ['ui.*']
```

In `frontend/package.json`, export the messages before the types:

```json
"generate": "php ../bin/console ux:translator:warm-cache && php ../bin/console liaison:generate"
```

Add a message to `translations/messages.en.yaml`:

```yaml
ui.greeting: "Welcome, %name%!"
```

Then use it in a Vue page:

```vue
<script setup lang="ts">
import { useTranslator } from '#liaison'

const { name } = defineProps<{ name: string }>()
const { trans } = useTranslator()
</script>

<template>
  <h1>{{ trans('ui.greeting', { '%name%': name }) }}</h1>
</template>
```

Switch languages with a normal link. If the locale changes during a visit, Liaison reloads the page.

## Server rendering

This puts the rendered HTML in the first response. Set `ssr: true` under `liaison`, then:

```sh
composer require symfony/http-client
pnpm --dir frontend run build:ssr
pnpm --dir frontend run ssr
```

The page source should now contain `data-server-rendered`. If the renderer is down or takes longer than `ssr_timeout` (1 second), the browser renders the page and Symfony logs a warning. To skip one page, call `render('About', $props, ssr: false)`.

The renderer listens on `127.0.0.1:13714`. Change that with `LIAISON_SSR_HOST` and `LIAISON_SSR_PORT`, and set `ssr_url` to match. Keep it off the public network. Restart it after each build.

## Deployment

Run these after `composer install`, with `APP_ENV=prod`. The build generates the types that `typecheck` reads, so keep this order.

```sh
pnpm --dir frontend install --frozen-lockfile
pnpm --dir frontend run build
pnpm --dir frontend run typecheck
```

Deploy `public/liaison/`, including `entrypoints.json`.

For server rendering, also run `pnpm --dir frontend run build:ssr`. Deploy `frontend/dist/`, `frontend/package.json` and `frontend/node_modules/`, and keep `node dist/ssr.js` running in `frontend/`.

In a [pnpm workspace](#join-a-pnpm-workspace), `frontend/node_modules/` only links to packages elsewhere. Collect them in one folder and deploy that instead:

```sh
pnpm --dir frontend --filter . deploy --prod /tmp/renderer
cp -R frontend/dist /tmp/renderer/
```

## Update your copy

The top entry in `liaison/CHANGELOG.md` is your version. Read the newer entries in the [current changelog](../CHANGELOG.md), then compare the two versions in a Liaison clone and merge what you need:

```sh
git diff v0.1.0 v0.2.0 -- liaison frontend
```

## Fix a broken setup

| Problem | Check |
| --- | --- |
| `liaison:generate` is unknown | The Composer mapping and `config/bundles.php`. Then run `composer dump-autoload` and `php bin/console cache:clear`. |
| Generation fails | The message names the file and property. Add `-v` for a stack trace. |
| An import is missing | `php bin/console debug:router <name>` should show `_liaison: true` and no `expose: false`. |
| The wrong page opens | `php bin/console router:match /your-path` |
| The page is blank | Failed requests in the browser's network tab, then `public/liaison/entrypoints.json`. If you stopped Vite, build again. |
