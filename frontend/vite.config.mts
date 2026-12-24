import { fileURLToPath } from "node:url";

import symfony from "@symfony/reprise/vite";
import vue from "@vitejs/plugin-vue";
import { defineConfig } from "vite";

import { liaison } from "../vendor/basteau/symfony-liaison/frontend/runtime/vite.ts";

const publicPath = "/liaison/";
const root = fileURLToPath(new URL("./", import.meta.url));
const projectDir = fileURLToPath(new URL("../", import.meta.url));

export default defineConfig(({ isSsrBuild }) => ({
  root,
  // Never remove files from an existing host asset directory.
  build: {
    assetsDir: ".",
    emptyOutDir: false,
    ...(isSsrBuild && {
      outDir: fileURLToPath(new URL("dist/ssr/", import.meta.url)),
    }),
  },
  base: publicPath,
  // Keep SSR peers in the same graph too, rather than resolving from vendor.
  ssr: { noExternal: true },
  plugins: [
    ...(isSsrBuild
      ? []
      : [
          symfony({
            outputPath: fileURLToPath(
              new URL("../public/liaison/", import.meta.url)
            ),
            publicPath,
          }),
        ]),
    vue(),
    liaison({ projectDir }),
  ],
  ...(!isSsrBuild && {
    input: { liaison: fileURLToPath(new URL("app.ts", import.meta.url)) },
  }),
}));
