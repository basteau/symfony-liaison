import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { defineConfig } from "vite";

import { liaison } from "./runtime/vite.ts";

const publicPath = "/liaison/";

export default defineConfig(({ isSsrBuild }) => ({
  // The output is outside the Vite root, so Vite only empties it on request.
  build: { assetsDir: ".", emptyOutDir: true },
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
