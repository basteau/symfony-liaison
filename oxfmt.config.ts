import { defineConfig } from "oxfmt";
import ultracite from "ultracite/oxfmt";

export default defineConfig({
  ...ultracite,
  ignorePatterns: [
    ...(ultracite.ignorePatterns ?? []),
    ".liaison-git/**",
    ".devenv/**",
    "**/vendor/**",
    "**/var/**",
    "**/dist/**",
    "**/frontend/generated/**",
    "**/public/build/**",
    "**/composer.{json,lock}",
    "**/pnpm-lock.yaml",
    "**/*.md",
  ],
});
