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
    "**/frontend/generated/**",
    "**/public/liaison/**",
    "**/composer.{json,lock}",
    "**/pnpm-lock.yaml",
    "**/*.md",
  ],
});
