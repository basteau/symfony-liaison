import symfony from "@symfony/reprise/vite";
import react from "@vitejs/plugin-react";
import { liaison, ssrDefine } from "liaison-starter/runtime/vite.ts";
import { defineConfig } from "vite";

const app = `${import.meta.dirname}/..`;

export default defineConfig(({ isSsrBuild }) => ({
  root: import.meta.dirname,
  base: "/react/",
  define: isSsrBuild ? ssrDefine(`${app}/public/react/entrypoints.json`) : {},
  ssr: { noExternal: true },
  build: {
    assetsDir: ".",
    emptyOutDir: !isSsrBuild,
    outDir: isSsrBuild ? `${app}/var/react-ssr` : `${app}/public/react`,
  },
  plugins: [
    ...(isSsrBuild
      ? []
      : [
          symfony({ outputPath: `${app}/public/react`, publicPath: "/react/" }),
        ]),
    react(),
    liaison({
      projectDir: "..",
      command: [process.execPath, "--run", "generate"],
    }),
  ],
  ...(!isSsrBuild && { input: { liaison: `${import.meta.dirname}/app.tsx` } }),
}));
