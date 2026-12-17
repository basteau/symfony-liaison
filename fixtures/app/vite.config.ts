import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { defineConfig } from "vite";

import { liaison } from "../../liaison/frontend/runtime/vite.ts";
import { verifyGraph } from "./tests/verify-graph.ts";

export default defineConfig(({ isSsrBuild, mode }) => ({
  resolve: { tsconfigPaths: true },
  plugins:
    isSsrBuild || mode === "test"
      ? [vue()]
      : [
          symfony({ outputPath: "public/liaison", publicPath: "/liaison/" }),
          vue(),
          liaison({ projectDir: "." }),
          verifyGraph,
        ],
  ...(!isSsrBuild && { input: { liaison: "./frontend/app.ts" } }),
}));
