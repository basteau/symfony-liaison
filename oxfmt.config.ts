import { defineConfig } from "oxfmt";
import ultracite from "ultracite/oxfmt";

export default defineConfig({
  ...ultracite,
  ignorePatterns: [
    ...(ultracite.ignorePatterns ?? []),
    ".devenv/**",
    "**/vendor/**",
    "**/var/**",
    "**/dist/**",
    "**/generated/**",
    "**/public/{liaison,react,svelte}/**",
    "**/composer.{json,lock}",
    "**/pnpm-lock.yaml",
    "**/*.md",
  ],
});
