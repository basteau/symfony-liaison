import { execFileSync } from "node:child_process";
import {
  mkdtempSync,
  readFileSync,
  rmSync,
  symlinkSync,
  writeFileSync,
} from "node:fs";
import { createRequire } from "node:module";
import { tmpdir } from "node:os";
import path from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";

import { afterAll, beforeAll, describe, expect, it } from "vitest";

const root = fileURLToPath(new URL("../../", import.meta.url));
const require = createRequire(path.join(root, "fixtures/app/package.json"));
const ts: typeof import("../../fixtures/app/node_modules/typescript") = require("typescript");
const directory = mkdtempSync(path.join(tmpdir(), "liaison-translator-"));
const translatorUrl = pathToFileURL(path.join(directory, "translator.js")).href;
const contextUrl = pathToFileURL(path.join(directory, "context.js")).href;

const options = {
  strict: true,
  noEmit: true,
  skipLibCheck: false,
  target: ts.ScriptTarget.ES2022,
  module: ts.ModuleKind.ESNext,
  moduleResolution: ts.ModuleResolutionKind.Bundler,
  types: [],
};

describe("domain-bound UX translations", () => {
  beforeAll(() => {
    writeFileSync(
      path.join(directory, "package.json"),
      JSON.stringify({ type: "module", imports: { "#liaison/*": "./*.ts" } })
    );
    symlinkSync(
      path.join(root, "fixtures/app/node_modules"),
      path.join(directory, "node_modules"),
      "dir"
    );
    execFileSync("php", [
      path.join(root, "tests/vue/fixtures/translations.php"),
      directory,
    ]);

    const template = readFileSync(
      path.join(directory, "translator.ts"),
      "utf-8"
    );

    const context = `
      import type { createTrans } from './translator.js';
      let trans: Awaited<ReturnType<typeof createTrans>>;
      export function setContext(value: typeof trans) { trans = value; }
      export const useContext = () => ({ trans });
    `;

    for (const [name, source] of [
      ["translator", template],
      ["context", context],
    ]) {
      writeFileSync(path.join(directory, `${name}.ts`), source);
      writeFileSync(
        path.join(directory, `${name}.js`),
        ts.transpileModule(source, { compilerOptions: options }).outputText
      );
    }

    writeFileSync(path.join(directory, "validators/context.ts"), context);
    writeFileSync(
      path.join(directory, "calls.ts"),
      readFileSync(path.join(root, "tests/vue/fixtures/translations.types.ts"))
    );
  });

  afterAll(() => rmSync(directory, { recursive: true, force: true }));

  it("checks the real template against real PHP-generated declarations", () => {
    const program = ts.createProgram(
      [path.join(directory, "calls.ts")],
      options
    );

    const diagnostics = ts.getPreEmitDiagnostics(program);

    const rendered = ts.formatDiagnosticsWithColorAndContext(diagnostics, {
      getCurrentDirectory: () => directory,
      getCanonicalFileName: (file) => file,
      getNewLine: () => "\n",
    });

    expect(rendered).toBe("");
  });

  it("suggests keys for partially typed IDs in the bound domain", () => {
    const file = path.join(directory, "completion.ts");
    const source = `import {useTranslator} from '#liaison/translations'; useTranslator().trans('ui.')`;
    writeFileSync(file, source);

    const service = ts.createLanguageService({
      ...ts.sys,
      useCaseSensitiveFileNames: () => ts.sys.useCaseSensitiveFileNames,
      getCurrentDirectory: () => directory,
      getDefaultLibFileName: ts.getDefaultLibFilePath,
      getCompilationSettings: () => options,
      getScriptFileNames: () => [file],
      getScriptVersion: () => "0",
      getScriptSnapshot(name) {
        const text = ts.sys.readFile(name);

        return text === undefined
          ? undefined
          : ts.ScriptSnapshot.fromString(text);
      },
    });

    const results = service.getCompletionsAtPosition(
      file,
      source.indexOf("ui.") + 3,
      {}
    );

    service.dispose();
    const names = results?.entries.map(({ name }) => name);
    expect(names).toContain("ui.greeting");
    expect(names).not.toContain("ui.validator");
  });

  it("keeps concurrent locale instances independent and formats ICU", async () => {
    const { createTrans } = await import(translatorUrl);
    const [en, fr] = await Promise.all([createTrans("en"), createTrans("fr")]);
    expect(en("ui.greeting", { "%name%": "Ada" })).toBe("Hello, Ada!");
    expect(fr("ui.greeting", { "%name%": "Ada" })).toBe("Bonjour, Ada !");
    expect(fr("ui.project_count", { count: 2 })).toBe("2 projets");
    expect(en("ui.repeated", { count: 2 })).toBe("2 items");
    expect(en("ui.select", { gender: "undeclared" })).toBe("They");
  });

  it("binds collisions before parameters and exports the composable", async () => {
    const { createTrans, useTranslator } = await import(translatorUrl);
    const { setContext } = await import(contextUrl);
    const fr = await createTrans("fr");
    expect(fr("ui.shared", { "%name%": "Ada" })).toBe("Ada");
    expect(fr.inDomain("validators")("ui.shared", { "%count%": 2 })).toBe(
      "2 errors"
    );
    expect(fr.inDomain("validators")("ui.mixed")).toBe("Invalid");
    setContext(fr);
    expect(useTranslator().trans("ui.save")).toBe("Enregistrer");
    expect(
      useTranslator("validators").trans("ui.shared", { "%count%": 2 })
    ).toBe("2 errors");
  });

  it.each([
    ["en", "Save"],
    ["fr", "Enregistrer"],
    ["fr_CA", "Enregistrer"],
    ["nonsense", "Save"],
    ["fr-CA", "Save"],
  ])("uses UX locale fallback policy for %s", async (locale, expected) => {
    const { createTrans } = await import(translatorUrl);
    const trans = await createTrans(locale);
    expect(trans("ui.save")).toBe(expected);
    expect(trans("ui.only_english")).toBe("English fallback");
  });
});
