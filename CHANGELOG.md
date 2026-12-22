# Changelog

In your app, the top entry of `liaison/CHANGELOG.md` is the version you copied.

## 0.1.1 (2026-12-22)

- `#liaison` imports are defined under `imports` in `frontend/package.json`.
- `action()` has the right type for Inertia's `<Link>`.
- Generated route files are smaller.
- The docs have complete examples.

## 0.1.0 (2026-12-22)

First numbered version. It supports PHP 8.2+, Symfony 7.4 to 8.2, Vue 3 and Inertia 3.

- Render Vue pages from Symfony routes, next to existing Twig pages.
- Generate typed imports from routes, DTOs, enums and uploads.
- Submit forms, run queries and send mutations with `useForm`, `useQuery` and `useMutation`.
- Load props later with `defer()`, `optional()`, `merge()` and `scroll()`.
- Show a Vue error page, render on the server and use Symfony translations when you enable them.
