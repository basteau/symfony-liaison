import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { liaison, ssrDefine } from "liaison-starter/runtime/vite.ts";
import { defineConfig } from "vite";

import { verifyGraph } from "./tests/verify-graph.ts";

const publicPath = "/liaison/";

export default defineConfig(({ isSsrBuild, mode }) => ({
  base: publicPath,
  define: isSsrBuild ? ssrDefine("public/liaison/entrypoints.json") : {},
  ssr: { noExternal: true },
  build: { assetsDir: "." },
  plugins:
    isSsrBuild || mode === "test"
      ? [vue()]
      : [
          symfony({ outputPath: "public/liaison", publicPath }),
          vue(),
          liaison({
            projectDir: ".",
            generatedDir: "frontend/generated",
            // The other two frontends may not be generated yet.
            command: [process.execPath, "--run", "typecheck:vue"],
          }),
          verifyGraph,
        ],
  ...(!isSsrBuild && { input: { liaison: "./frontend/app.ts" } }),
}));
