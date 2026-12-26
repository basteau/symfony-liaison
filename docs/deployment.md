# Deployment

Build the assets once, then deploy them with the matching app. Production needs Node.js only if you enable [server rendering](#server-rendering).

## Build and deploy

Build in a clean workspace with PHP **and development dependencies** available. Use the same route and translation configuration as production:

```sh
composer install --no-interaction
pnpm --dir frontend install --frozen-lockfile
APP_ENV=prod APP_DEBUG=0 pnpm --dir frontend run build
```

The build needs PHPStan and the Composer package, including its Vite plugin. Key build caches on both lockfiles. Generation mirrors the package's `frontend/runtime/*.ts` except `vite.ts` into `frontend/generated/runtime/`; Vite imports its plugin directly from Composer's vendor directory. Don't install npm dependencies in `vendor/`.

Deploy the matching app and `public/liaison/` including `entrypoints.json`. Use a clean runtime stage with `APP_ENV=prod APP_DEBUG=0 composer install --no-dev --optimize-autoloader`. Don't copy development caches, `node_modules` or generated TypeScript into the runtime, and don't regenerate on the server. In `prod`, Liaison rejects manifests pointing to a Vite development server.

Switch the app and built assets together. Keep the previous release available for rollback and retain its hashed chunks while old tabs may still request them. Before directing traffic to a new release, load a page through the real proxy, check that its scripts load, verify `Cache-Control: private, no-store` and `Vary: X-Inertia`, then follow an Inertia link and submit a form with invalid and valid data using a test account.

**Reverse proxies.** Only the PHP app needs the public [trusted proxy configuration](https://symfony.com/doc/current/deployment/proxies.html). If the proxy strips `/team`, it must supply the prefix to Symfony, for example via a trusted `X-Forwarded-Prefix`. Preserve the public host, scheme, port, cookies, inertia headers and 303/409 responses. Trust only known proxies and headers they overwrite.

**Verify a release.** Run `APP_ENV=prod php bin/console liaison:doctor` from the PHP app. It checks the manifest and, when enabled, checks that the renderer runs the same client build. Use `--ssr` for opt-in pages. Failures exit nonzero. Generated sources aren't required at runtime.

With SSR, also check an actual application page through the proxy for `data-server-rendered` in the response HTML. The renderer's private `/health` only checks liveness.

## Server rendering

Server rendering (SSR) needs one always-running Node.js server. Symfony sends it the resolved page on initial GET requests. The browser hydrates the HTML. Inertia visits go straight to Symfony. The installed `frontend/ssr.ts` passes the app and the framework's own render function to one server:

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

Run `build:ssr` before you build the image, in the same workspace as the client build. Save this file in the project root:

```dockerfile
# Dockerfile.ssr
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
    build:
      context: .
      dockerfile: Dockerfile.ssr
    environment:
      LIAISON_SSR_HOST: 0.0.0.0
    networks: [rendering]
    restart: unless-stopped
networks:
  rendering:
    internal: true
```

</details>

**Failure behavior.** A mismatched build, full queue or failed render logs an error with the reason, component and elapsed time. The browser renders the page instead. The server admits 16 requests including the active render, serializes renders to isolate users and skips expired work. Keep clocks synchronized across hosts: `ssr.timeout` gives PHP and node one shared deadline (default one second). If an async render never settles, restart the server and check the page's async setup.
