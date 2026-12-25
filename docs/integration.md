# Integration and deployment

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
  "#liaison/*": ["./generated/*.ts"],
  "vue": ["./node_modules/vue"],
  "@inertiajs/vue3": ["./node_modules/@inertiajs/vue3"]
}
```

For React or Svelte, map that framework and its Inertia adapter instead, as in the [starters](../frontend/). Vue's compiler looks for the nearest `tsconfig.json` when resolving `defineProps<Props>()`. For the layout above, add `{"extends":"../ui/web/tsconfig.json"}` to `modules/tsconfig.json` or merge the aliases into its existing config.

After changing roots, review the installer diff for `tsconfig.json` includes and the Vite plugin's `watch` list. Add custom PHP, serializer metadata and Twig roots there. Keep the frontend and any existing asset build in separate output directories. If moving `public/liaison/`, update Vite's base, Reprise's `publicPath` and `outputPath`, `liaison.entrypoints_file` and your ignore rules together.

## Existing Vite projects

For a separate build, choose a `frontend_dir` of its own. A Vite config at the Symfony root doesn't interfere with installation in `frontend/`. In the target directory, `vite.config.js`, `.mjs`, `.cjs`, `.ts` or `.cts` stops installation before any files are written. The installer won't create a competing `vite.config.mts`. It leaves an existing `.mts` and other edited files intact and prints proposed diffs. Rerunning with identical files leaves their timestamps unchanged.

For **one root build**, keep your existing `package.json` and Vite config. Skip the installer and use the `vue`, `react` or `svelte` starter in `vendor/basteau/symfony-liaison/frontend/` as a reference. Copy its `app.ts` (or `app.tsx`) into `frontend/`, keep the default `frontend_dir: frontend`, and merge the starter's dependencies into your root package. Add a `generate` script running `php bin/console liaison:generate` and run `node --run generate` before starting Vite or type-checking. In the root TypeScript config include your pages, entry and generated sources. Map the two Liaison aliases above to `./frontend/generated/` instead of `./generated/`.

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

`generatedDir` is relative to the Vite root. Keep the entry name `liaison`. This example writes both entries to `public/shared/`, leaving `public/build/` alone. Set `liaison.entrypoints_file` to `'%kernel.project_dir%/public/shared/entrypoints.json'` and deploy that build instead of `public/liaison/`. Run your root package scripts instead of the `pnpm --dir frontend` commands below.

## Layout and document

`frontend/app.ts` calls Inertia's own `createInertiaApp()`, so every [Inertia option](https://inertiajs.com/docs/v3/installation/client-side-setup) works as documented. Liaison supplies only `resolve`. A Vue layout renders a `<slot />`:

```ts
import { createInertiaApp } from '@inertiajs/vue3'
import { resolve } from '#liaison'
import AppLayout from './layouts/AppLayout.vue'

export default createInertiaApp({
  resolve,
  layout: () => AppLayout,
  title: title => `${title} · Projects`,
  withApp(app, { ssr }) {
    app.config.throwUnhandledErrorInProduction = ssr
    // app.use(plugin) also runs here, once per server-rendered page.
  },
})
```

Keep `throwUnhandledErrorInProduction` when you use Vue with server rendering. Without it Vue only logs a failed render in production, and the visitor gets broken HTML instead of a page rendered by the browser. React and Svelte need no such setting: `createInertiaApp({ resolve })` is a complete entry. Keep the default export, because the [SSR entry](#server-rendering) uses the same app.

To customize the HTML document, set `liaison.template` to a Twig template extending `@Liaison/app.html.twig`. Preserve the CSRF meta tag, page data and asset tags. With React, keep the `assets.refresh` block too: the Vite development server needs it for hot reload. Use normal anchors for Twig navigation; disable Turbo interception on links entering the Inertia app.

## Translations

Enable Symfony translation and allowlist **public** messages. For example:

```yaml
# config/packages/liaison.yaml
framework:
  default_locale: en
  enabled_locales: [en, fr]
  translator:
    fallbacks: [en]

liaison:
  translations:
    domains: [messages]
    keys_patterns: ['ui.*']
```

`liaison:generate` uses `framework.enabled_locales` or the default locale when none are configured. Include the default locale. Add `ui.greeting: 'Welcome, %name%!'` to `translations/messages.en.yaml`, supply the French equivalent, then regenerate. No separate UX bundle setup is required.

```ts
import { trans } from '#liaison/translations'

trans('ui.greeting', { '%name%': 'Ada' })
```

The default domain is `messages`. To use another exported domain, bind it once, e.g. `const validators = trans.inDomain('validators')`. Use the public name, never the `+intl-icu` suffix. Classic placeholders keep their `%` signs. ICU parameters follow the message, e.g. `{ count: 2 }` for a plural. Keep names and types consistent across locales and don't mix classic and ICU definitions for the same key. Narrow ambiguous keys before calling `trans`. The translator loads for the current request; changing locale reloads the document.

## Security

- Authorize every read and write in Symfony. Exported routes and catalogs are public. Hiding a link or excluding a route from generation does not protect it. Use explicit DTOs rather than exposing entities or sensitive getters.
- Keep the app same-origin. On unsafe Liaison requests the server checks CSRF. The client sends the `liaison-csrf` meta value as `X-CSRF-Token` and the current path and query as `X-Liaison-Page`. Preserve `X-Liaison-Submission` through inertia writes and their redirects so errors belong to one attempt. Never forward these headers to another origin. Configure trusted hosts and proxies for the browser's actual scheme, host, port and base path.
- By default Liaison uses Symfony's same-origin protection. For session tokens, enable Symfony CSRF protection, set `liaison.csrf_id: liaison_form` and keep that ID out of `stateless_token_ids`. Redirect validation needs a session regardless of CSRF strategy.
- Preserve private, no-store page responses and `Vary: X-Inertia` through proxies. Never share request-specific routing, translations or user state between SSR requests.

## Production

Build in a clean workspace with PHP **and development dependencies** available. Use the same route and translation configuration as production:

```sh
composer install --no-interaction
pnpm --dir frontend install --frozen-lockfile
APP_ENV=prod APP_DEBUG=0 pnpm --dir frontend run build
```

The build needs PHPStan and the Composer package, including its Vite plugin. Key build caches on both lockfiles. Generation mirrors the package's `frontend/runtime/*.ts` except `vite.ts` into `frontend/generated/runtime/`; Vite imports its plugin directly from Composer's vendor directory. Don't install npm dependencies in `vendor/`.

Deploy the matching app and `public/liaison/` including `entrypoints.json`. Use a clean runtime stage with `APP_ENV=prod APP_DEBUG=0 composer install --no-dev --optimize-autoloader`. Don't copy development caches, `node_modules` or generated TypeScript into the runtime, and don't regenerate on the server. In `prod`, Liaison rejects manifests pointing to a Vite development server.

Switch the app and built assets together. Keep the previous release available for rollback and retain its hashed chunks while old tabs may still request them. Before directing traffic to a new release, load a page through the real proxy, check that its scripts load, verify `Cache-Control: private, no-store` and `Vary: X-Inertia`, then follow an Inertia link and submit a form with invalid and valid data using a test account.

### Server rendering

SSR needs one always-running Node.js server. Symfony sends it the resolved page on initial GET requests. The browser hydrates the HTML. Inertia visits go straight to Symfony. The installed `frontend/ssr.ts` passes the app and the framework's own render function to one server:

```ts
import { renderToString } from 'vue/server-renderer'
import { serve } from '#liaison/server'
import app from './app'

serve(app, renderToString)
```

React uses `renderToString` from `react-dom/server` and Svelte uses `render` from `svelte/server`.

With SSR, visitors see a form before its JavaScript runs. A submit in that moment lacks the CSRF headers and gets a 403. Disable the submit button until the page hydrates:

```ts
const hydrated = ref(false)
onMounted(() => { hydrated.value = true })
```

Bind `:disabled="!hydrated"` on the button, as in the [Vue editor](../fixtures/app/frontend/components/ProjectEditor.vue), [React page](../fixtures/app/react/pages/Projects/Show.tsx) and [Svelte page](../fixtures/app/svelte/pages/Projects/Show.svelte).

Install `symfony/http-client` with composer. Build the client first, then run the following in the same build workspace. The SSR build embeds the fingerprint of `public/liaison/entrypoints.json`. If you move the manifest, point `ssrDefine()` in the vite config and `liaison.entrypoints_file` at the same file.

```sh
pnpm --dir frontend run build:ssr
```

Deploy `frontend/dist/ssr/` and `frontend/package.json` together. Keep `node frontend/dist/ssr/ssr.js` running and restart it on each release. Liaison doesn't manage the process.

```yaml
# config/packages/liaison.yaml
liaison:
  ssr: true
```

The default is `http://127.0.0.1:13714`. If the server runs elsewhere, replace `ssr: true` with `ssr: { url: 'http://ssr:13714' }`. Bind node to the corresponding private interface with `LIAISON_SSR_HOST` and `LIAISON_SSR_PORT`. Never expose the renderer publicly: it receives user data and returns trusted HTML.

Pass `ssr: false` to `render()` to skip a page, or set `ssr.enabled: false` and opt in with `ssr: true` on selected pages.

<details>
<summary>Example: a private renderer on a docker network</summary>

Build from the same release as the PHP app, with the project root as build context.

```dockerfile
FROM node:24-alpine
WORKDIR /app
COPY frontend/package.json ./
COPY frontend/dist/ssr/ ./dist/ssr/
USER node
CMD ["node", "dist/ssr/ssr.js"]
```

Add the private network to your existing app alongside its normal networks. Set `ssr.url` to `http://ssr:13714` in Symfony.

```yaml
# compose.yaml
services:
  app:
    networks: [default, rendering]
  ssr:
    image: my-app-ssr:${RELEASE}
    environment:
      LIAISON_SSR_HOST: 0.0.0.0
    networks: [rendering]
    restart: unless-stopped
networks:
  rendering:
    internal: true
```

</details>

**Reverse proxies.** Only the PHP app needs the public [trusted proxy configuration](https://symfony.com/doc/current/deployment/proxies.html). If the proxy strips `/team`, it must supply the prefix to Symfony, for example via a trusted `X-Forwarded-Prefix`. Preserve the public host, scheme, port, cookies, inertia headers and 303/409 responses. Trust only known proxies and headers they overwrite.

**Verify a release.** Run `APP_ENV=prod php bin/console liaison:doctor` from the PHP app. It checks the manifest and, when enabled, checks that the renderer runs the same client build. Use `--ssr` for opt-in pages. Failures exit nonzero. Generated sources aren't required at runtime. Also check an actual application page through the proxy for `data-server-rendered` in the response HTML. The renderer's private `/health` only checks liveness.

**Failure behavior.** A mismatched build, full queue or failed render logs a warning with the component and elapsed time. The browser renders the page instead. The server admits 16 requests including the active render, serializes renders to isolate users and skips expired work. Keep clocks synchronized across hosts: `ssr.timeout` gives PHP and node one shared deadline (default one second). If an async render never settles, restart the server and check the page's async setup.

## Troubleshooting

| Symptom | First check |
| --- | --- |
| Unknown command | Check `config/bundles.php`, then `php bin/console list liaison`. |
| Missing controller import | Run `php bin/console debug:router <name>`. Check `_liaison`, exposure, full namespace and duplicate imports. |
| Missing `Props` or stale types | Run `php bin/console liaison:generate -v`. Check `vendor/bin/phpstan`, `analysis_dirs`, static render names and the reported source line. |
| Type error in `pages.check.ts` | The named page expects props that Symfony doesn't send. Compare its declared props with the keys in `render()`; mark deferred props optional. |
| "No request context yet" | An endpoint or `trans` ran while a module loaded. Move the call into the component or function that uses it. |
| Wrong or blank page | Check `php bin/console router:match /your-path`, page filename case, browser asset requests and `public/liaison/entrypoints.json`. Rebuild after stopping Vite. |
| 403 on save | Check permissions, CSRF meta tag, origin, headers and proxy settings before changing access rules. |
| 403 from curl or a script | Send the headers a browser sends: an `Origin` that matches the URL, and an `X-CSRF-Token` with the content of the page's `liaison-csrf` meta tag. |
| Validation gives an exception instead of field errors | Check the mapped DTO, `X-Inertia`, session cookie and `X-Liaison-Page`. The return URL must match a local, participating, non-JSON GET route. |
| No translator or missing key | Check both allowlists, locale catalogs and placeholders, then regenerate and reload. |
