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

Use `pnpm --dir ui/web` instead of `pnpm --dir frontend`. The installer adjusts paths for the nested directory. A `*` matches one directory: `modules/Catalog/UI/Pages/Show.vue` becomes `Catalog/Show`. Keep page names unique. `analysis_dirs` names PHP directories containing render calls and shared providers, not Vue globs.

For pages outside the frontend package, ensure TypeScript can resolve the same dependencies and aliases as Vite. For example, merge these `compilerOptions.paths` into `ui/web/tsconfig.json` if those files fall outside the scope of its `package.json` imports:

```json
{
  "#liaison": ["./generated/liaison.ts"],
  "#liaison/*": ["./generated/*.ts"],
  "vue": ["./node_modules/vue"],
  "@inertiajs/vue3": ["./node_modules/@inertiajs/vue3"]
}
```

Vue's compiler looks for the nearest `tsconfig.json` when resolving `defineProps<Props>()`. For the layout above, add `{"extends":"../ui/web/tsconfig.json"}` to `modules/tsconfig.json` or merge the aliases into its existing config.

After changing roots, review the installer diff for `tsconfig.json` includes and the Vite plugin's `watch` list. Add custom PHP, serializer metadata and Twig roots there. Keep the frontend and any existing asset build in separate output directories. If moving `public/liaison/`, update Vite's base, Reprise's `publicPath` and `outputPath`, `liaison.entrypoints_file` and your ignore rules together.

## Layout and document

Configure the app in `frontend/liaison.ts`. The layout should render a `<slot />`:

```ts
import { defineLiaison } from '#liaison'
import AppLayout from './layouts/AppLayout.vue'

export default defineLiaison({
  layout: AppLayout,
  title: title => `${title} · Projects`,
})
```

To customize the HTML document, set `liaison.template` to a Twig template extending `@Liaison/app.html.twig`. Preserve the CSRF meta tag, page data and asset tags. Use normal anchors for Twig navigation; disable Turbo interception on links entering the Vue app.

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
import { useTranslator } from '#liaison'

const { trans } = useTranslator()
trans('ui.greeting', { '%name%': 'Ada' })
```

The default domain is `messages`. To use another exported domain, bind it once, e.g. `useTranslator('validators')`. Use the public name, never the `+intl-icu` suffix. Classic placeholders keep their `%` signs. ICU parameters follow the message, e.g. `{ count: 2 }` for a plural. Keep names and types consistent across locales and don't mix classic and ICU definitions for the same key. Narrow ambiguous keys before calling `trans`. The translator loads for the current request; changing locale reloads the document.

## Security

- Authorize every read and write in Symfony. Exported routes and catalogs are public. Hiding a link or excluding a route from generation does not protect it. Use explicit DTOs rather than exposing entities or sensitive getters.
- Keep the app same-origin. On unsafe Liaison requests the server checks CSRF. The client sends the `liaison-csrf` meta value as `X-CSRF-Token` and the current path and query as `X-Liaison-Page`. Never forward them to another origin. Configure trusted hosts and proxies for the browser's actual scheme, host, port and base path.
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

Install `symfony/http-client` and set `liaison.ssr: true`. After the client build, use the same generated files:

```sh
pnpm --dir frontend run build:ssr
pnpm --dir frontend run ssr
```

Deploy `frontend/dist/ssr/` and the frontend package manifest with the renderer. Supervise the Node process and restart it on each release. Keep the listener private. `LIAISON_SSR_HOST` and `LIAISON_SSR_PORT` default to `127.0.0.1` and `13714`; match `liaison.ssr_url` to the renderer. If rendering fails or times out, Vue renders in the browser. Pass `ssr: false` to `render()` to skip a page.

The PHP timeout defaults to one second. The renderer serializes Vue renders because Inertia shares page state inside the process. If a render exceeds five seconds, the renderer rejects further renders until the original work finishes. If it never finishes, restart that worker and check the page's async setup. Monitor a rendered page as well as `/health`: the process can answer health checks while pages fall back to browser rendering.

## Troubleshooting

| Symptom | First check |
| --- | --- |
| Unknown command | Check `config/bundles.php`, then `php bin/console list liaison`. |
| Missing controller import | Run `php bin/console debug:router <name>`. Check `_liaison`, exposure, full namespace and duplicate imports. |
| Missing `Props` or stale types | Run `php bin/console liaison:generate -v`. Check `vendor/bin/phpstan`, `analysis_dirs`, static render names and the reported source line. |
| Wrong or blank page | Check `php bin/console router:match /your-path`, page filename case, browser asset requests and `public/liaison/entrypoints.json`. Rebuild after stopping Vite. |
| 403 on save | Check permissions, CSRF meta tag, origin, headers and proxy settings before changing access rules. |
| Validation gives an exception instead of field errors | Check the mapped DTO, `X-Inertia`, session cookie and `X-Liaison-Page`. The return URL must match a local, participating, non-JSON GET route. |
| No translator or missing key | Check both allowlists, locale catalogs and placeholders, then regenerate and reload. |
