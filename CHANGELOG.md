# Changelog

## Unreleased

Breaking change: the PHP namespace is now `Basteau\Liaison`. Update imports, bundle registration and service references, clear the Symfony cache and regenerate frontend contracts. The Composer name stays `basteau/symfony-liaison`. The `v0.2.0` tag predates the rename.

## 0.2.0 (2026-12-24)

Breaking change: Liaison is now a Composer bundle (`basteau/symfony-liaison`) for PHP `^8.4.1` and Symfony `^7.4` or `^8.2`.

- `liaison:install` scaffolds an app-owned frontend and preserves existing files. `liaison:generate` supplies contracts, runtime sources and optional public translations.
- PHPStan infers page and shared props. Generated controller and DTO imports retain the full PHP namespace.
- Controller functions return typed targets for Inertia links, redirect forms and JSON requests. `useForm` binds model state to a native form; `useSubmission` supports other field libraries.
- Translation configuration uses explicit domain and key allowlists. `useTranslator` binds a domain before translating.

For an existing app, review the [installation steps](docs/getting-started.md), remove conflicting local bundle autoload mappings, merge scaffold differences and update imports and calls before rebuilding. There is no compatibility layer for earlier APIs.

## 0.1.1 (2026-12-22)

Improved frontend import resolution, link typing and generated route size.

## 0.1.0 (2026-12-22)

Initial release with Symfony and Vue pages, forms, JSON requests, deferred props, translations and optional server rendering.
