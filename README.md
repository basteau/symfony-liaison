# Symfony Liaison

Add Vue 3 pages to a Symfony application one route at a time. Symfony handles routing, validation and access control. Inertia v3 connects each controller to its Vue page, without a separate API for page rendering.

**[Get started →](docs/getting-started.md)** Set up Liaison in an existing or minimal new Symfony project, then create your first page.

## How it works

A Symfony controller calls `$liaison->render('About', $props)`. Liaison loads `frontend/pages/About.vue` and passes those props to it. The first request loads a complete HTML document; subsequent Inertia visits update the Vue page without reloading the document.

Liaison also generates TypeScript modules from exposed Symfony routes and PHP DTOs. Import controller methods in Vue for typed URLs, forms and JSON requests. Symfony remains the source of truth for routes and request validation.

## Adopt it at your own pace

Keep existing Twig pages, layouts and asset builds. Enable Liaison only on the routes you choose, and use ordinary links when moving between Twig and Vue.

Liaison is a **copy-in starter**: its PHP bundle and Vue runtime live in your application, where you can read and change them. Composer and your JavaScript package manager install their dependencies. There is no separate Liaison package to install.

The default setup renders Vue in the browser. Translations and server-side rendering are optional; a Node.js server is only needed in production if you enable server-side rendering.

## Where to go next

| Goal | Read |
| --- | --- |
| Set up Liaison and build a first page | [Getting started](docs/getting-started.md) |
| Add navigation, page data, forms and JSON requests | [Developer guide](docs/guide.md) |
| Change folders or fit an existing build | [Customization](docs/guide.md#custom-folders-and-namespaces) · [Existing workflows](docs/guide.md#existing-workflows) |
| Try the full demo application | [Run the example](docs/guide.md#run-the-example) |
| Deploy or maintain your copy | [Deployment](docs/guide.md#deployment) · [Maintenance](docs/guide.md#maintenance) |
