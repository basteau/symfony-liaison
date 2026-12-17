# Migrate to the copy-in starter

Use this guide if your app depends on `kuleuven/liaison-bundle` and `@kuleuven/liaison-vue`. For a new integration, follow the [six-step quickstart](../README.md#add-one-page).

Your app now owns the PHP bundle, Twig shell, Vue runtime, and build configuration. You can edit them directly and skip private package distribution. You also take responsibility for reviewing upstream fixes and updating dependencies.

## Replace the packages

Work on a branch. Save a working build and the HTML of an existing Twig page for comparison.

1. Copy [`liaison/`](../liaison) next to your app’s `composer.json`. Add the [PHP dependencies](../README.md#2-add-the-php-dependencies) directly to the app. Keep any optional Symfony packages your app uses.
2. Keep your controllers and routes. Move any `liaison.namespaces` mappings to [TypeScript paths](guide.md#custom-folders-and-namespaces). Remove the YAML key before switching bundles so Symfony can load the new configuration.
3. Add the [local PSR-4 mapping](../README.md#3-register-the-local-bundle). Run `composer remove kuleuven/liaison-bundle` and remove its path repository from `composer.json`. Check Flex’s changes. Keep exactly one `LiaisonBundle` entry in `config/bundles.php` and run `composer dump-autoload`.
4. Check [CSRF settings](guide.md#csrf-and-authentication). If you use `src/Dto/Frontend`, set `dto_dirs: [src/Dto/Frontend]` under `liaison`. Re-enable [translations](guide.md#translations) and [server rendering](guide.md#server-rendering) if needed.
5. Choose a frontend layout below. Replace old imports and remove `@kuleuven/liaison-vue` from your dependencies. Remove calls to `liaison:install` from scripts and deployment jobs.

### Choose a frontend layout

- **Use the included build.** Move your pages, layout, and customizations into `liaison/frontend`. Keep the starter’s default `frontend_dir`. Ignore `/public/liaison/` in Git.
- **Keep your current build.** For the old `frontend/` layout, set `frontend_dir: frontend` under `liaison`. Merge the [frontend dependencies](../liaison/frontend/package.json) and adapt your [Vite configuration and aliases](guide.md#existing-workflows). Keep your existing package manager and lockfile.

| Old import | Local replacement |
| --- | --- |
| `@kuleuven/liaison-vue` | `#liaison-runtime` |
| `@kuleuven/liaison-vue/server` | `#liaison-server` |
| `@kuleuven/liaison-vue/vite` | Relative path to `runtime/vite.ts` from your Vite config |

## Verify the migration

Check that the Vite entry is named `liaison` and the manifest path matches `entrypoints_file`. For the included build, follow [Build and verify](../README.md#6-build-and-verify) with an existing route. For a shared build, reinstall dependencies and regenerate bindings before type checking and building.

Compare the original Twig page with its saved HTML. Test a direct Vue page load, an Inertia visit, and an invalid form submission.

Deploy PHP, client assets, and any SSR build together. Roll back the same set if a check fails.

## Review future updates

Record the Liaison revision you copied in your app’s commit message. [Compare revisions on GitHub](https://github.com/basteau/symfony-liaison/compare) and review changes under `liaison/`.

Merge the changes you want into your source files. Review [dependency changes](../liaison/frontend/package.json) and refresh lockfiles. Regenerate bindings and repeat the migration checks.

## Design choices

- [shadcn/ui](https://ui.shadcn.com/docs/cli) inspired source ownership and reviewing diffs before updates. The [registry format](https://ui.shadcn.com/docs/registry/registry-item-json) separates source files, dependencies, and development tools.
- [TanStack Start](https://github.com/TanStack/router/blob/main/docs/start/framework/react/build-from-scratch.md) inspired explicit entry points and per-request context. Liaison generates bindings from [Symfony’s routes](https://symfony.com/doc/7.4/routing.html) and loads Vue pages on demand.
- [Symfony 7.4](https://symfony.com/releases/7.4) supports PHP 8.2. The PHP Reprise and UX 3 versions we tested require PHP 8.4 or later. Using the Reprise [Vite plugin](https://vite.dev/guide/backend-integration.html) with a dedicated manifest keeps the host Twig layout independent.
