import { fileURLToPath } from "node:url";

import symfony from "@symfony/reprise/vite";
import react from "@vitejs/plugin-react";
import { defineConfig } from "vite";

import {
  liaison,
  ssrDefine,
} from "../vendor/basteau/symfony-liaison/frontend/runtime/vite.ts";

const publicPath = "/liaison/";
const root = fileURLToPath(new URL("./", import.meta.url));
const projectDir = fileURLToPath(new URL("../", import.meta.url));

const outputPath = fileURLToPath(
  new URL("../public/liaison/", import.meta.url)
);

export default defineConfig(({ isSsrBuild }) => ({
  root,
  define: isSsrBuild ? ssrDefine(`${outputPath}entrypoints.json`) : {},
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
    ...(isSsrBuild ? [] : [symfony({ outputPath, publicPath })]),
    react(),
    liaison({ projectDir }),
  ],
  ...(!isSsrBuild && {
    input: { liaison: fileURLToPath(new URL("app.tsx", import.meta.url)) },
  }),
}));
