import { execFileSync } from "node:child_process";
import {
  cpSync,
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

const contextUrl = pathToFileURL(
  path.join(directory, "runtime/context.js")
).href;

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
      path.join(root, "tests/frontend/fixtures/translations.php"),
      directory,
    ]);

    for (const target of [directory, path.join(directory, "validators")]) {
      cpSync(
        path.join(root, "frontend/runtime"),
        path.join(target, "runtime"),
        { recursive: true }
      );
    }

    for (const name of ["translator", "runtime/context"]) {
      const source = readFileSync(path.join(directory, `${name}.ts`), "utf-8");
      writeFileSync(
        path.join(directory, `${name}.js`),
        ts.transpileModule(source, { compilerOptions: options }).outputText
      );
    }

    writeFileSync(
      path.join(directory, "calls.ts"),
      readFileSync(
        path.join(root, "tests/frontend/fixtures/translations.types.ts")
      )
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
    const source = `import { trans } from '#liaison/translations'; trans('ui.')`;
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

  it("translates in the bound domain and the current locale", async () => {
    const { createTrans, trans } = await import(translatorUrl);
    const { setContext } = await import(contextUrl);
    const validators = trans.inDomain("validators");
    setContext({ trans: await createTrans("fr") });
    expect(trans("ui.save")).toBe("Enregistrer");
    expect(trans("ui.shared", { "%name%": "Ada" })).toBe("Ada");
    expect(validators("ui.shared", { "%count%": 2 })).toBe("2 errors");
    expect(validators("ui.mixed")).toBe("Invalid");
    setContext({ trans: await createTrans("en") });
    expect(trans("ui.save")).toBe("Save");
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
