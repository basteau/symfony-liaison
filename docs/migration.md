# Owning the integration

New app integration? Start with the [six-step quickstart](../README.md#add-one-page).

The application owns the PHP bundle, Twig shell, Vue runtime and build configuration. This removes private package distribution and lets teams change individual files. Each team also takes responsibility for reviewing upstream fixes, updating third-party dependencies and testing its copy. A shared package can still be easier for many applications that must stay on the same release.

## Move from the packaged version

Work on a branch. Keep a working build and a sample Twig response for comparison.

1. Copy [`liaison/`](../liaison) and add the [PHP requirements](../README.md#2-add-the-php-dependencies) directly to the host app. Keep any optional Symfony packages your app uses.
2. Remove `kuleuven/liaison-bundle` and its path repository. Check Flex’s changes. Restore your app’s config, add the local PSR-4 mapping and register `LiaisonBundle` once. Run `composer dump-autoload`.
3. Keep your routes and controllers. For the previous layout, set `frontend_dir: frontend` and `dto_dirs: [src/Dto/Frontend]`. Move `namespaces` mappings to [TypeScript paths](guide.md#custom-folders-and-namespaces) and remove the YAML key. Enable [translations](guide.md#translations) if used.
4. Either move your pages, layout and customizations into the copied frontend or [merge with your build](guide.md#existing-workflows). Replace the old Vue package imports using the table below. Remove `@kuleuven/liaison-vue` and `liaison:install` from dependencies and scripts.
5. Check the entry name (`liaison`), manifest location and CSRF settings. Run generation, type checks and the client build. Test a direct load, an Inertia visit, an invalid submission and a legacy Twig page. Deploy PHP, assets and any SSR build together. Roll back the same set if a check fails.

| Old import | Local replacement |
| --- | --- |
| `@kuleuven/liaison-vue` | `#liaison-runtime` |
| `@kuleuven/liaison-vue/server` | `#liaison-server` |
| `@kuleuven/liaison-vue/vite` | Relative path to `runtime/vite.ts` from Vite config |

## Review future updates

Record the source revision in your integration commit with `git -C ../symfony-liaison rev-parse HEAD`. From the app root, substitute that revision for `OLD` and a reviewed revision for `NEW`.

```sh
git -C ../symfony-liaison diff OLD NEW -- liaison
```

Merge the changes you want. Review [dependency changes](../liaison/frontend/package.json), refresh lockfiles, rebuild and repeat the integration checks. Keep your changes in source files. The generator owns `generated/`.

## Design and verification

- [shadcn/ui](https://ui.shadcn.com/docs/cli) inspired the source preview and update diff. Its [registry format](https://ui.shadcn.com/docs/registry/registry-item-json) separates source files and runtime and build dependencies. Git and a private frontend manifest cover those needs here.
- [TanStack Start](https://github.com/TanStack/router/blob/main/docs/start/framework/react/build-from-scratch.md) inspired explicit entry points and per-request context. Liaison generates bindings from [Symfony’s final route collection](https://symfony.com/doc/7.4/routing.html) and loads Vue pages on demand.
- [Symfony 7.4](https://symfony.com/releases/7.4) supports PHP 8.2. The PHP Reprise and UX 3 packages tested require PHP 8.4+. The default [Vite integration](https://vite.dev/guide/backend-integration.html) uses the Reprise plugin and a dedicated manifest. Installing PHP Reprise through Flex in a test app also changed the host Twig layout.
- [Fresh-app checks](../scripts/check-copy.sh) compare the original Twig response and asset files before and after the copy on Symfony 7.4 and 8.2. The [fixture](../fixtures/app) exercises a shared build, translations, login, forms and SSR. A separate Symfony 7.4 trial verified a service-ID route and external Vue module in Chromium with both dev and built assets.
