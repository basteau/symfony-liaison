import { svelte } from "@sveltejs/vite-plugin-svelte";
import symfony from "@symfony/reprise/vite";
import { liaison, ssrDefine } from "liaison-starter/runtime/vite.ts";
import { defineConfig } from "vite";

const app = `${import.meta.dirname}/..`;

export default defineConfig(({ isSsrBuild }) => ({
  root: import.meta.dirname,
  base: "/svelte/",
  define: isSsrBuild ? ssrDefine(`${app}/public/svelte/entrypoints.json`) : {},
  ssr: { noExternal: true },
  build: {
    assetsDir: ".",
    emptyOutDir: !isSsrBuild,
    outDir: isSsrBuild ? `${app}/var/svelte-ssr` : `${app}/public/svelte`,
  },
  plugins: [
    ...(isSsrBuild
      ? []
      : [
          symfony({
            outputPath: `${app}/public/svelte`,
            publicPath: "/svelte/",
          }),
        ]),
    svelte(),
    liaison({
      projectDir: "..",
      command: [process.execPath, "--run", "generate"],
    }),
  ],
  ...(!isSsrBuild && { input: { liaison: `${import.meta.dirname}/app.ts` } }),
}));
