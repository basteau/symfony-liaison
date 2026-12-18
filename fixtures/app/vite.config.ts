import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { defineConfig } from "vite";

import { liaison } from "../../frontend/runtime/vite.ts";
import { verifyGraph } from "./tests/verify-graph.ts";

const publicPath = "/liaison/";

export default defineConfig(({ isSsrBuild, mode }) => ({
  base: publicPath,
  build: { assetsDir: "." },
  resolve: { tsconfigPaths: true },
  plugins:
    isSsrBuild || mode === "test"
      ? [vue()]
      : [
          symfony({ outputPath: "public/liaison", publicPath }),
          vue(),
          liaison({ projectDir: "." }),
          verifyGraph,
        ],
  ...(!isSsrBuild && { input: { liaison: "./frontend/app.ts" } }),
}));
