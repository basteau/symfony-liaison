import { liaison } from "@kuleuven/liaison-vue/vite";
import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { defineConfig } from "vite";

import { verifyGraph } from "./tests/verify-graph.ts";

export default defineConfig(({ isSsrBuild, mode }) => {
  if (isSsrBuild || mode === "test") {
    return { plugins: [vue()] };
  }

  return {
    input: { app: "./frontend/app.ts" },
    plugins: [symfony(), vue(), liaison(), verifyGraph],
  };
});
