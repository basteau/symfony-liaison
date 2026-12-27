# Deployment

Build, deploy and check a release of an app that uses liaison. The build needs node.js and the development packages. The server needs only PHP. Before a first release, read what your app must protect itself in [security](security.md).

## Build and deploy

Run the build in a clean checkout, for example in CI. Composer needs [access to the private repository](getting-started.md#install-in-ci) in both the build and the release.

1. Install the packages. Include composer's development packages, because the build reads types with phpstan:

   ```sh
   composer install --no-interaction
   pnpm --dir frontend install --frozen-lockfile
   ```

2. Build the frontend with the production configuration:

   ```sh
   APP_ENV=prod APP_DEBUG=0 pnpm --dir frontend run build
   ```

   The command writes the assets to `public/liaison/`. It fails if a page doesn't match its controller.

3. Copy the app and `public/liaison/` to a new release directory. Leave out `vendor/`, `var/` and `frontend/`. Don't run `liaison:generate` there.

4. In the release directory, install the packages for production:

   ```sh
   APP_ENV=prod APP_DEBUG=0 composer install --no-dev --optimize-autoloader --no-interaction
   ```

5. Check the release before it gets visitors:

   ```sh
   APP_ENV=prod php bin/console liaison:doctor
   ```

   The command fails if `public/liaison/entrypoints.json` is missing or comes from the vite server. It doesn't check that the scripts in that file exist. With server rendering, it also checks the renderer, so run it after you [restart the renderer](server-rendering.md#run-the-renderer).

6. Switch the PHP code and `public/liaison/` at the same time. Keep the previous release for a rollback.

Open tabs can still request scripts of the previous release. Copy its files into the new `public/liaison/`, except `entrypoints.json` and `manifest.json`.

For the steps that every symfony app needs, such as migrations, see [symfony's deployment guide](https://symfony.com/doc/current/deployment.html).

## Verify a release

Use a test account on the public URL:

1. Open a page with the browser's network panel open. Every script must load.
2. Follow a link to another liaison page. The page changes without a full reload.
3. Submit a form with an invalid value. The error appears next to the field.
4. Submit the form with a valid value, and check that it is saved.

If a step fails, look up the symptom in [troubleshooting](troubleshooting.md).

## Run behind a proxy

Skip this section if your app has no reverse proxy, load balancer or CDN.

1. Tell symfony which [proxies and headers to trust](https://symfony.com/doc/current/deployment/proxies.html), and set `trusted_hosts`. Trust only headers that your proxy overwrites. Without the public scheme, host and port, reloads go to the wrong URL and the [CSRF check](security.md#choose-a-csrf-strategy) can refuse a form.
2. Let the proxy pass cookies, `303` and `409` responses, and all request and response headers of the app, such as `X-Inertia`, `Origin` and `Sec-Fetch-Site`.
3. Don't cache pages in the proxy. They contain the data of one user. Check that the headers arrive:

   ```sh
   curl -sI https://example.com/projects
   ```

   Expect `private` and `no-store` in `Cache-Control`, and `X-Inertia` in `Vary`. Use the URL of a liaison page that you can open without signing in.

### Serve the app under a path

The proxy can serve the app under a path such as `/team` and remove that path from the request. Symfony and vite must then both know the path.

1. Let the proxy send `X-Forwarded-Prefix: /team`, and trust the header in symfony:

   ```yaml
   # config/packages/framework.yaml
   framework:
       trusted_proxies: '10.0.0.10' # the address of your proxy
       trusted_headers: ['x-forwarded-for', 'x-forwarded-host', 'x-forwarded-proto', 'x-forwarded-port', 'x-forwarded-prefix']
   ```

2. In `frontend/vite.config.mts`, add `basePath` below `publicPath`, and use it in the two existing lines:

   ```ts
   const publicPath = '/liaison/'
   const basePath = process.env.PUBLIC_BASE_PATH ?? ''

   // In defineConfig():
   base: `${basePath}${publicPath}`,

   // In plugins:
   symfony({ outputPath, publicPath, basePath }),
   ```

3. Build with the path:

   ```sh
   APP_ENV=prod APP_DEBUG=0 PUBLIC_BASE_PATH=/team pnpm --dir frontend run build
   ```

Without `basePath`, the first script loads but the page's own scripts and styles return `404`.

## Next steps

- [Server rendering](server-rendering.md), when visitors or search engines must get the page's HTML before its javascript runs.
