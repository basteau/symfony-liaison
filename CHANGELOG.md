# Changelog

The top entry is the version of your copy. Breaking changes say what to change in your app.

## Unreleased

The `#liaison` imports moved from `paths` in `frontend/tsconfig.json` to `imports` in `frontend/package.json`. If you changed `paths`, for example for another namespace, move that change too. If you load pages from modules, keep your `paths` and `tsconfigPaths: true` in `vite.config.mts`.

- Clearer docs, with complete examples.
- Fixed: `action()` now has the right type for Inertia's `<Link>`.
- Generated route files are smaller, because they no longer contain diagnostics.

## 0.1.0 (2026-12-22)

First numbered version. It supports PHP 8.2+, Symfony 7.4 to 8.2, Vue 3 and Inertia 3.

- Render Vue pages from Symfony routes, next to existing Twig pages.
- Generate typed imports from routes, DTOs, enums and uploads.
- Submit forms, run queries and send mutations with `useForm`, `useQuery` and `useMutation`.
- Load props later with `defer()`, `optional()`, `merge()` and `scroll()`.
- Show a Vue error page, render on the server and use Symfony translations when you enable them.
