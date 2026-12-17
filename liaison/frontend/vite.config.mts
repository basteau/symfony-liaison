import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { defineConfig } from "vite";

import { liaison } from "./runtime/vite.ts";

export default defineConfig(({ isSsrBuild }) => ({
  build: { emptyOutDir: false },
  resolve: { tsconfigPaths: true, dedupe: ["vue", "@inertiajs/vue3"] },
  plugins: isSsrBuild
    ? [vue()]
    : [
        symfony({
          outputPath: "../../public/liaison",
          publicPath: "/liaison/",
        }),
        vue(),
        liaison(),
      ],
  ...(!isSsrBuild && { input: { liaison: "./app.ts" } }),
}));
