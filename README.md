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

The `basteau/symfony-liaison` Composer package supplies the bundle, generator and frontend runtime. You own the frontend app and use Inertia's own adapter for your framework. Each controller method becomes a typed function that returns the URL and method, ready for an Inertia link, a redirect form or a JSON request:

```ts
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'

const project = Projects.show({ id: '42' }) // <Link href={project}> or <Link :href="project">
const shareUrl = Projects.show.absolute({ id: '42' })
```

**[Install and render your first page](docs/getting-started.md)** · [Pages, forms and translations](docs/guide.md) · [Existing projects](docs/existing-projects.md) · [Security](docs/security.md) · [Deployment](docs/deployment.md) · [Troubleshooting](docs/troubleshooting.md) · [API and limitations](docs/reference.md)

Requires PHP `^8.4.1` and Symfony `^7.4` or `^8.2`. Builds use PHPStan, Node.js and the application's frontend dependencies. Production needs Node.js only for optional server rendering.

[Contributing](https://github.com/basteau/symfony-liaison/blob/main/CONTRIBUTING.md) · [Changelog](CHANGELOG.md) · [MIT license](LICENSE)
