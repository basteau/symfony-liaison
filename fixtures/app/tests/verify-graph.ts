import assert from "node:assert/strict";

import type { Plugin } from "vite";

export const verifyGraph: Plugin = {
  name: "fixture:verify-graph",
  apply: "build",
  generateBundle(_, bundle) {
    const chunks = Object.values(bundle).filter(
      (entry) => entry.type === "chunk"
    );

    const closure = (source: string) => {
      const root = chunks.find((chunk) =>
        chunk.facadeModuleId?.endsWith(source)
      );

      assert.ok(root, `Missing entry ${source}`);

      const included = new Set([root]);

      for (const chunk of included) {
        for (const file of chunk.imports) {
          const dependency = bundle[file];

          if (dependency?.type === "chunk") {
            included.add(dependency);
          }
        }
      }

      return [...included];
    };

    const eager = closure("/frontend/app.ts");

    const code = (group: typeof chunks) =>
      group.map((chunk) => chunk.code).join("\n");

    const layout = code(eager);
    assert.match(layout, /project_index/u);
    assert.match(layout, /\/about/u);
    assert.doesNotMatch(
      layout,
      /project_show|project_rename|project_search|update_preferences/u
    );
    assert.doesNotMatch(code(chunks), /liaison-unused-route-marker/u);

    const modules = eager.flatMap((chunk) => Object.keys(chunk.modules));
    assert.doesNotMatch(
      modules.join("\n"),
      /\/pages\/|\/translations\/locales\//u
    );

    for (const locale of ["en", "fr"]) {
      closure(`/translations/locales/${locale}.js`);
    }

    const show = code(closure("/Projects/Show.vue"));
    const index = code(closure("/Projects/Index.vue"));
    assert.match(show, /project_rename/u);
    assert.doesNotMatch(show, /project_search|update_preferences/u);
    assert.match(index, /project_search/u);
    assert.match(index, /update_preferences/u);
    assert.doesNotMatch(index, /project_rename/u);

    const bytes = eager.reduce(
      (sum, chunk) => sum + Buffer.byteLength(chunk.code),
      0
    );

    this.info(`Verified lazy pages and catalogs; ${bytes} eager JS bytes.`);
  },
};
