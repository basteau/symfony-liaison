import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { defineConfig } from "vite";

import { liaison } from "./runtime/vite.ts";

const publicPath = "/liaison/";

export default defineConfig(({ isSsrBuild }) => ({
  build: { assetsDir: ".", emptyOutDir: false },
  base: publicPath,
  resolve: { tsconfigPaths: true, dedupe: ["vue", "@inertiajs/vue3"] },
  plugins: isSsrBuild
    ? [vue()]
    : [
        symfony({
          outputPath: "../public/liaison",
          publicPath,
        }),
        vue(),
        liaison(),
      ],
  ...(!isSsrBuild && { input: { liaison: "./app.ts" } }),
}));
