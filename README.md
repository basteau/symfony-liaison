# Symfony Liaison

Add Vue 3 pages to a Symfony app one route at a time. Your Twig pages and asset build stay as they are, and Symfony keeps handling routing, validation and access control.

```php
return $liaison->render('About', ['name' => 'Ada']);
```

This renders `frontend/pages/About.vue` with a `name` prop. [Inertia](https://inertiajs.com) loads the next Vue page without a full reload, so pages need no separate API.

Liaison also generates TypeScript from your routes and PHP data classes. Links, forms and JSON requests in Vue are checked against your controllers.

**[Get started](docs/getting-started.md)** · [Guide](docs/guide.md) · [Integration](docs/integration.md) · [Reference](docs/reference.md)

## When to use it

| You want | Use |
| --- | --- |
| Full Vue pages in a Symfony app, with types | Liaison |
| Small Vue widgets inside Twig pages | [Symfony UX Vue](https://symfony.com/bundles/ux-vue) |
| React, Svelte or an installable Inertia bundle | [nytodev/inertia-bundle](https://github.com/nytodev/inertia-bundle) |

## What you need

PHP 8.2+, Symfony 7.4+ and Node.js 24.15+ or 26+. Production only needs Node.js for [server rendering](docs/integration.md#server-rendering).

You copy two folders into your app, `liaison/` and `frontend/`, and own them from then on. The [changelog](CHANGELOG.md) shows what changed since your copy. Before 1.0, a new version can break existing code.

Liaison is available under the [MIT license](LICENSE). To work on it, read [CONTRIBUTING.md](CONTRIBUTING.md).
