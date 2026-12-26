# Symfony Liaison

Build Vue, React or Svelte pages alongside Twig pages in a Symfony app. Symfony handles routes, authorization and validation. [Inertia](https://inertiajs.com) handles navigation, so a page doesn't need a separate API.

```php
return $liaison->render('About', ['name' => 'Ada']);
```

In `frontend/pages/About.vue`, use the props inferred from PHP:

```vue
<script setup lang="ts">
import type { Props } from '#liaison/pages/About'
defineProps<Props>()
</script>

<template><h1>Hello, {{ name }}!</h1></template>
```

Or in `frontend/pages/About.tsx`:

```tsx
import type { Props } from '#liaison/pages/About'

export default function About({ name }: Props) {
  return <h1>Hello, {name}!</h1>
}
```

The `basteau/symfony-liaison` Composer package supplies the bundle, generator and frontend runtime. You own the frontend app and use Inertia's own adapter for your framework.

## Add it with a coding agent

Open your agent in the Symfony project and paste this prompt:

```text
Add basteau/symfony-liaison to this Symfony app and move one page to it.

First look at how this app handles pages, forms, auth, tests and frontend builds. Use the frontend framework it already has. If it has none, ask me to choose vue, react or svelte. Suggest one small page with a form and ask me to confirm it.

Install the package:
composer config repositories.liaison vcs https://github.com/basteau/symfony-liaison
composer require basteau/symfony-liaison
If composer can't read the repository, stop and ask me for access.

Then follow vendor/basteau/symfony-liaison/docs/getting-started.md. The docs in that directory match the installed version, so use them instead of what you remember.

Keep every other page and the existing build working. The moved page must look the same as before. Send only the fields the page shows.

Add this line to AGENTS.md:
Before changing a Liaison page, form or endpoint, read the matching file in vendor/basteau/symfony-liaison/docs/. Afterwards run the frontend's `typecheck` script.

You're done when the frontend build and `APP_ENV=prod php bin/console liaison:doctor` pass, the page and its form work in a browser with valid and invalid input, and the other pages still load. Tell me what you couldn't check, and how to inspect the page with the Inertia devtools (see "Inspect requests" in docs/guide.md).
```

## Install it yourself

Requires PHP `^8.4.1` and Symfony `^7.4` or `^8.2`. Builds use PHPStan, Node.js and the application's frontend dependencies. Production needs Node.js only for optional server rendering.

The repository is private, so [give Composer read access](docs/getting-started.md#install-the-bundle) first. Replace `vue` with `react` or `svelte` if you prefer:

```sh
composer config repositories.liaison vcs https://github.com/basteau/symfony-liaison
composer require basteau/symfony-liaison
composer require --dev 'phpstan/phpstan:^2.4.1'
php bin/console liaison:install vue
pnpm --dir frontend install
```

Then [render your first page](docs/getting-started.md#connect-a-route-to-a-page). If your app already has a Vite build, read [existing projects](docs/existing-projects.md) before you run the installer.

## Call controllers from the frontend

Each controller method becomes a typed function that returns the URL and method, ready for an Inertia link, a redirect form or a JSON request:

```ts
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'

const project = Projects.show({ id: '42' }) // <Link href={project}> or <Link :href="project">
const shareUrl = Projects.show.absolute({ id: '42' })
```

**[Install and render your first page](docs/getting-started.md)** · [Pages, forms and translations](docs/guide.md) · [Existing projects](docs/existing-projects.md) · [Security](docs/security.md) · [Deployment](docs/deployment.md) · [Troubleshooting](docs/troubleshooting.md) · [API and limitations](docs/reference.md)

[Contributing](https://github.com/basteau/symfony-liaison/blob/main/CONTRIBUTING.md) · [Changelog](CHANGELOG.md) · [MIT license](LICENSE)
