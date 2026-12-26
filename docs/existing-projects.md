# Existing projects

Choose your own directories, or add Liaison to a Vite build you already have. Skip this page if you use the default directories and a separate Vite build.

## Project layout

Set project-relative roots in `config/packages/liaison.yaml` **before** running `php bin/console liaison:install`. For example, with an existing `modules/` directory:

```yaml
liaison:
  frontend_dir: ui/web
  page_dirs: [ui/web/pages, 'modules/*/UI/Pages']
  analysis_dirs: [src, modules]
  dto_dirs: ['modules/*/UI/View']
```

Use `pnpm --dir ui/web` instead of `pnpm --dir frontend`. The installer adjusts paths for the nested directory. A `*` matches one directory: `modules/Catalog/UI/Pages/Show.vue` (or `.tsx`, `.svelte`) becomes `Catalog/Show`. Keep page names unique. `analysis_dirs` names PHP directories containing render calls and shared providers, not page globs.

For pages outside the frontend package, ensure TypeScript can resolve the same dependencies and aliases as Vite. For example, merge these `compilerOptions.paths` into `ui/web/tsconfig.json` if those files fall outside the scope of its `package.json` imports:

```json
{
  "#liaison": ["./generated/liaison.ts"],
  "#liaison/*": ["./generated/*"],
  "vue": ["./node_modules/vue"],
  "@inertiajs/vue3": ["./node_modules/@inertiajs/vue3"]
}
```

For React or Svelte, map that framework and its Inertia adapter instead, as in the [starters](../frontend/). Vue's compiler looks for the nearest `tsconfig.json` when resolving `defineProps<Props>()`. For the layout above, add `{"extends":"../ui/web/tsconfig.json"}` to `modules/tsconfig.json` or merge the aliases into its existing config.

After changing roots, review the installer diff for `tsconfig.json` includes and the Vite plugin's `watch` list. Add custom PHP, serializer metadata and Twig roots there. Keep the frontend and any existing asset build in separate output directories. If moving `public/liaison/`, update Vite's base, Reprise's `publicPath` and `outputPath`, `liaison.entrypoints_file` and your ignore rules together.

## Shared styles

A Liaison page has its own HTML document. It doesn't extend your Twig layout, so it starts without that layout's styles, scripts and markup. It does set the `viewport` meta tag, so if your layout lacks that tag, the page looks different on phones. Import the styles that both kinds of page need in `frontend/app.ts` (`app.tsx` for React):

```ts
import '../assets/app.css'
```

Rebuild shared navigation as a [frontend layout](guide.md#layout-and-document). For a stylesheet in `public/`, a favicon or other tags in the document head, create a template of your own:

```twig
{# templates/liaison.html.twig #}
{% extends '@Liaison/app.html.twig' %}

{% block stylesheets %}
    <link rel="icon" href="{{ asset('favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('shop.css') }}">
    {{ parent() }}
{% endblock %}
```

`asset()` needs `symfony/asset` and keeps the URLs correct when a proxy serves the app under a path such as `/team`. Then set the template in the configuration:

```yaml
# config/packages/liaison.yaml
liaison:
  template: liaison.html.twig
```

When you move Twig markup to Vue or React, watch the gap between inline elements such as a label and its button. Both frameworks remove whitespace that contains a line break. In Vue, keep the elements on one line. In React, write `{" "}` between them. Svelte keeps the gap.

## Existing Vite projects

A separate build is the default and leaves your existing build untouched. Choose one root build if you want a single dev server and shared chunks.

For a separate build, choose a `frontend_dir` of its own. A Vite config at the Symfony root doesn't interfere with installation in `frontend/`. In the target directory, `vite.config.js`, `.mjs`, `.cjs`, `.ts` or `.cts` stops installation before any files are written. The installer won't create a competing `vite.config.mts`. It leaves an existing `.mts` and other edited files intact and prints proposed diffs. Rerunning with identical files leaves their timestamps unchanged.

For **one root build**, keep your existing `package.json` and Vite config. Skip the installer and use the `vue`, `react` or `svelte` starter in `vendor/basteau/symfony-liaison/frontend/` as a reference. Copy its `app.ts` (or `app.tsx`) into `frontend/`, keep the default `frontend_dir: frontend`, and merge the starter's dependencies into your root package. Add a `generate` script running `php bin/console liaison:generate` and run `node --run generate` before starting Vite or type-checking. If the root has no `tsconfig.json`, start from the starter's. In the root TypeScript config include your pages, entry and generated sources. Map the two Liaison aliases above to `./frontend/generated/` instead of `./generated/`.

Merge these settings into the root Vite config, keeping your existing entries and only one instance of each plugin. Replace `vue()` with your framework's plugin:

```js
import symfony from '@symfony/reprise/vite'
import vue from '@vitejs/plugin-vue'
import { liaison } from './vendor/basteau/symfony-liaison/frontend/runtime/vite.ts'

export default {
  base: '/shared/',
  build: { assetsDir: '.', emptyOutDir: false },
  plugins: [
    symfony({ outputPath: 'public/shared', publicPath: '/shared/' }),
    vue(),
    liaison({ projectDir: '.', generatedDir: 'frontend/generated' }),
  ],
  input: { host: './host.ts', liaison: './frontend/app.ts' },
}
```

`generatedDir` is relative to the Vite root. Keep the entry name `liaison`. This example writes both entries to `public/shared/`, leaving `public/build/` alone. Set `liaison.entrypoints_file` to `'%kernel.project_dir%/public/shared/entrypoints.json'` and deploy that build instead of `public/liaison/`.

Run your root package scripts instead of the `pnpm --dir frontend` commands in the other pages.
