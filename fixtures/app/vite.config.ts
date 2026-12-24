import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { liaison } from "liaison-starter/runtime/vite.ts";
import { defineConfig } from "vite";

import { verifyGraph } from "./tests/verify-graph.ts";

const publicPath = "/liaison/";

export default defineConfig(({ isSsrBuild, mode }) => ({
  base: publicPath,
  build: { assetsDir: "." },
  plugins:
    isSsrBuild || mode === "test"
      ? [vue()]
      : [
          symfony({ outputPath: "public/liaison", publicPath }),
          vue(),
          liaison({ projectDir: ".", generatedDir: "frontend/generated" }),
          verifyGraph,
        ],
  ...(!isSsrBuild && { input: { liaison: "./frontend/app.ts" } }),
}));
