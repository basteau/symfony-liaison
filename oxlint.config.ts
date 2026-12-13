import { defineConfig } from "oxlint";
import antiSlop from "ultracite/oxlint/anti-slop";
import core from "ultracite/oxlint/core";
import vitest from "ultracite/oxlint/vitest";
import vue from "ultracite/oxlint/vue";

export default defineConfig({
  env: core.env,
  extends: [core, vue, vitest, antiSlop],
  overrides: [
    {
      files: ["**/*.vue"],
      rules: { "unicorn/filename-case": ["error", { case: "pascalCase" }] },
    },
  ],
  ignorePatterns: [
    ...(core.ignorePatterns ?? []),
    ".liaison-git/**",
    ".devenv/**",
    "**/vendor/**",
    "**/var/**",
    "**/dist/**",
    "**/frontend/generated/**",
    "**/public/build/**",
  ],
});
