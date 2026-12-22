# Symfony Liaison

Add Vue 3 pages to a Symfony app one route at a time. Keep your existing Twig pages and asset build. Symfony still handles routing, validation and access control.

**[Get started](docs/getting-started.md)** with a new or existing Symfony app, or [try the demo](docs/guide.md#run-the-example).

## From controller to Vue page

```php
return $liaison->render('About', ['name' => 'Ada']);
```

This renders `frontend/pages/About.vue` with a `name` prop. Symfony serves the initial HTML document. On subsequent visits between Vue pages, Inertia v3 updates the page without a full reload. You don’t need a separate API to pass data to the page.

Liaison also generates TypeScript imports from Symfony routes and PHP data classes. Use them in Vue to build links, submit forms and make JSON requests without repeating URL patterns or field definitions.

## What lives in your app

You copy two folders into your project: [the PHP bundle and Twig template](liaison/) and [the Vue runtime and Vite build](frontend/). You own the source and decide which updates to bring in. By default, Vue runs in the browser and Node.js is only needed for development and builds.

The [developer guide](docs/guide.md) covers navigation, forms, [custom folders](docs/guide.md#custom-folders-and-namespaces), [server rendering](docs/guide.md#server-rendering) and [deployment](docs/guide.md#deployment).
