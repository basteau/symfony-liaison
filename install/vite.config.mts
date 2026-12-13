import { liaison } from "@kuleuven/liaison-vue/vite";
import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { defineConfig } from "vite";

export default defineConfig(({ isSsrBuild, mode }) => {
  if (isSsrBuild || mode === "test") {
    return { plugins: [vue()] };
  }

  return {
    input: { app: "./frontend/app.ts" },
    plugins: [symfony(), vue(), liaison()],
  };
});
