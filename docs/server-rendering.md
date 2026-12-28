# Server rendering

With server rendering (SSR), the first response already contains the page's HTML, so visitors and search engines can read it before any javascript runs. Without SSR, the browser builds the page from its props.

You don't need SSR to use or [deploy](deployment.md) liaison. It costs you:

- a node.js process, the renderer, that must always run next to symfony
- components that also run in node.js, where `window` and `document` don't exist
- submit buttons that stay disabled until the page's javascript runs

Only the first page of a visit uses the renderer. After that, the browser builds each page.

## Turn it on

1. Install the HTTP client that symfony uses to call the renderer:

   ```sh
   composer require symfony/http-client
   ```

2. Turn on SSR in production only. The renderer needs built browser scripts, not the vite server:

   ```yaml
   # config/packages/liaison.yaml
   when@prod:
       liaison:
           ssr: true
   ```

   `php bin/console liaison:install vue --ssr` creates this file for you. If you already have one, the command prints the lines to add.

3. Build the browser scripts first, and then the renderer:

   ```sh
   APP_ENV=prod APP_DEBUG=0 pnpm --dir frontend run build
   pnpm --dir frontend run build:ssr
   ```

4. Start the renderer:

   ```sh
   node frontend/dist/ssr/ssr.js
   ```

5. In a second terminal, clear symfony's cache and start the app. `variables_order` lets PHP's web server read `APP_ENV`:

   ```sh
   APP_ENV=prod APP_DEBUG=0 php bin/console cache:clear
   APP_ENV=prod APP_DEBUG=0 php -d variables_order=EGPCS -S 127.0.0.1:8000 -t public
   ```

6. In a third terminal, check the HTML of a page that opens without signing in:

   ```sh
   curl -s http://127.0.0.1:8000/projects | grep data-server-rendered
   ```

   The output contains the text of your page. If not, see [when a render fails](#when-a-render-fails).

7. On every page with a form, [disable the submit button until hydration](#disable-forms-until-hydration). Liaison doesn't do this for you.

### Choose which pages use it

Pass `ssr: true` or `ssr: false` to `render()` to override the configuration for one page, as in `$liaison->render('Projects/Show', $props, ssr: false)`.

## Disable forms until hydration

Hydration is the moment when the page's javascript takes over the HTML from the server. A form that is submitted before it has no CSRF header, so symfony answers `403`. Keep the submit button disabled until then:

```vue
<!-- frontend/components/ProjectEditor.vue -->
<script setup lang="ts">
import { onMounted, ref } from 'vue'
import * as Projects from '#liaison/App/Controller/ProjectsController'
import { Form } from '#liaison/inertia'
import type { Props } from '#liaison/pages/Projects/Show'
import Field from './Field.vue'

const { project } = defineProps<{ project: Props['project'] }>()
const { fields } = Projects.rename
const hydrated = ref(false)

onMounted(() => {
  hydrated.value = true
})
</script>

<template>
  <Form v-slot="{ processing }" :action="Projects.rename({ id: project.id })">
    <Field :of="fields.name" label="Name" :initial="project.name" />
    <button :disabled="!hydrated || processing">Save</button>
  </Form>
</template>
```

Disable only the button. If a field is disabled when `Form` mounts, a later reset empties it.

In svelte use [`onMount`](../fixtures/app/svelte/pages/Projects/Show.svelte). In react use a [`useHydrated` hook](../fixtures/app/react/hydrated.ts).

## Run the renderer

Add these steps to your [release](deployment.md#build-and-deploy):

1. After the normal build, run `pnpm --dir frontend run build:ssr` in the same checkout. The renderer only works with the browser scripts from that build.
2. Deploy `frontend/dist/ssr/` and `frontend/package.json`, and keep their paths. The renderer doesn't need `node_modules/`.
3. Restart `node frontend/dist/ssr/ssr.js` when you switch to the new release. Use a process manager such as systemd, because liaison doesn't start it.
4. Run `APP_ENV=prod php bin/console liaison:doctor`. It fails if symfony can't reach the renderer or if the renderer comes from another build. Add `--ssr` if only some pages use SSR.
5. Open a page on the public URL and search its source for `data-server-rendered`. The doctor command doesn't render a page.

> [!WARNING]
> Never make the renderer reachable from the internet. It has no authentication, receives your users' data, and stops when anyone requests `/shutdown`.

### Use another host or port

The default is `127.0.0.1:13714`. To change it, set both sides:

| Side | Setting |
| --- | --- |
| Renderer | The environment variables `LIAISON_SSR_HOST` and `LIAISON_SSR_PORT` |
| Symfony | `ssr: { url: 'http://ssr:13714' }` instead of `ssr: true` |

If the two run on different hosts, synchronize their clocks, because symfony sends a deadline as a time of day.

If you moved the asset manifest, use the same file in `liaison.entrypoints_file` and in `ssrDefine()` in the vite config.

### Run it in docker

Let the installer write the image and the configuration. Replace `vue` with your framework:

```sh
php bin/console liaison:install vue --ssr=docker
```

The command creates `Dockerfile.ssr` in the project root and sets `ssr.url` to `http://ssr:13714` in `config/packages/liaison.yaml`. If that file already exists, the command prints the lines to add.

It also prints this block. Merge it into the compose file that you use in production. Here `app` is your existing PHP service:

```yaml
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

The private network keeps the renderer away from the internet. Run both builds before `docker compose build`, because the image copies `frontend/dist/ssr/`.

For the PHP service itself, see [run in frankenphp](deployment.md#run-in-frankenphp).

## When a render fails

The visitor still gets the page: symfony sends the props and the browser builds it. Symfony logs `Liaison SSR failed` with the component. For an error inside a component, that message only says `500`, and the cause is in the renderer's own output.

| Cause | What to do |
| --- | --- |
| `window is not defined`, or another browser API is missing | Move the code to `onMounted` in vue, `useEffect` in react or `onMount` in svelte. |
| `SSR build mismatch` | Deploy the browser scripts and the renderer from the same build, and restart the renderer. |
| `did not finish rendering before the deadline` | Load slow data in the controller, not with `await` in the component's setup. |
| `A previous render is still running after timeout` | Restart the renderer. No page renders on the server until the stuck one ends. |
| `Render queue full` | Turn off SSR for slow pages. The renderer accepts 16 pages at a time and renders them one by one. |

With vue, keep the `app.config.throwUnhandledErrorInProduction = ssr` line in `frontend/app.ts`. Without it, a failed render sends broken or empty HTML.

A render has one second, including the time in the queue. The visitor waits during that time. Change the limit with `ssr: { timeout: 2 }`.

## Next steps

- [Clear state when the user changes](security.md#clear-state-when-the-user-changes), before you add a store or a query client. The renderer serves all users from one process.
- [Configuration](reference.md#configuration), when you need the exact `ssr` options and defaults.
