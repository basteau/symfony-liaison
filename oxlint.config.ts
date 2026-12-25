import { defineConfig } from "oxlint";
import antiSlop from "ultracite/oxlint/anti-slop";
import core from "ultracite/oxlint/core";
import react from "ultracite/oxlint/react";
import vitest from "ultracite/oxlint/vitest";
import vue from "ultracite/oxlint/vue";

export default defineConfig({
  env: core.env,
  extends: [core, vue, vitest, antiSlop],
  overrides: [
    {
      files: ["**/*.{vue,svelte}", "**/pages/**/*.tsx", "**/AppLayout.tsx"],
      rules: { "unicorn/filename-case": ["error", { case: "pascalCase" }] },
    },
    {
      // React's rules misread Vue composables, which look like hooks.
      files: ["**/react/**"],
      plugins: [...(core.plugins ?? []), ...(react.plugins ?? [])],
      rules: react.rules,
    },
    {
      files: ["**/frontend/pages/**/*.vue"],
      // Deferred props are absent until Inertia loads them.
      rules: { "vue/require-default-prop": "off" },
    },
  ],
  ignorePatterns: [
    ...(core.ignorePatterns ?? []),
    ".devenv/**",
    "**/vendor/**",
    "**/var/**",
    "**/dist/**",
    "**/generated/**",
    "**/public/{liaison,react,svelte}/**",
  ],
});
