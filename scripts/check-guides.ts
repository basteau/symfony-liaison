// pnpm run test:guides — follow the guides in a fresh Symfony app, then type check and test the result.
import { execFileSync } from "node:child_process";
import {
  appendFileSync,
  existsSync,
  mkdirSync,
  mkdtempSync,
  readFileSync,
  rmSync,
  writeFileSync,
} from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

const root = path.join(import.meta.dirname, "..");
const work = mkdtempSync(path.join(tmpdir(), "liaison-guides-"));
const app = path.join(work, "app");

// A reader starts outside this workspace, without the settings that pnpm passes to its scripts.
const env = Object.fromEntries(
  Object.entries(process.env).filter(([name]) => !/^p?npm_/iu.test(name))
);

const run = (cwd: string, command: string) => {
  try {
    execFileSync("bash", ["-ceo", "pipefail", command], {
      cwd,
      env: { ...env, COMPOSER_NO_INTERACTION: "1" },
      maxBuffer: 2 ** 26,
      stdio: "pipe",
    });
  } catch (error) {
    // SAFETY: execFileSync throws the output of the failed command.
    const { stdout, stderr } = error as { stdout: Buffer; stderr: Buffer };

    throw new Error(`${command}\n${stdout}${stderr}`, { cause: error });
  }
};

/** The code blocks of a guide that start with a comment that names their file. */
const examples = (guide: string) =>
  [
    ...readFileSync(path.join(root, "docs", guide), "utf-8").matchAll(
      /^(?<indent> *)```\w+\n(?<code> *(?:<\?php\n)?(?:\/\/|#|<!--|\{#) (?<file>[\w./+-]+\.\w+)(?: -->| #\})?\n.*?)^ *```/gmsu
    ),
  ].map(({ groups }) => ({
    file: groups?.file ?? "",
    // An example in a numbered step is indented.
    code: (groups?.code ?? "").replaceAll(
      new RegExp(`^${groups?.indent}`, "gmu"),
      ""
    ),
  }));

const method = /function (?<name>\w+)\(/u;

/** Put the imports and the methods of an example into its class. A method with the same name is replaced. */
const merge = (source: string, example: string) => {
  const imports = example.match(/^use .+;\n/gmu) ?? [];

  const added = example
    .replaceAll(/^(?:\/\/|use) .+\n/gmu, "")
    .trim()
    .replaceAll(/^(?=.)/gmu, "    ");

  const name = added.match(method)?.groups?.name;

  const [head = "", ...body] = source.split(
    /(?<=^(?:final .*class .*\n)\{\n)/mu
  );

  const members = body
    .join("")
    .replace(/\}\n$/u, "")
    .split(/(?<=^ {4}\}\n)/mu);

  const kept = members.filter(
    (member) => member.match(method)?.groups?.name !== name
  );

  const missing = imports.filter((line) => !head.includes(line));

  return `${head.replace(/(?=^use )/mu, missing.join(""))}${kept.join("").trimEnd()}\n\n${added}\n}\n`;
};

const typecheck = () => run(app, "pnpm --dir frontend run typecheck");

const follow = (guide: string, wanted = /./u) => {
  for (const [index, { file, code }] of examples(guide).entries()) {
    if (!wanted.test(file)) {
      continue;
    }

    // Each example with configuration gets its own file, which Symfony merges.
    const target = path.join(
      app,
      file.startsWith("config/")
        ? file.replace(/(?=\.yaml$)/u, `_${path.parse(guide).name}_${index}`)
        : file
    );

    mkdirSync(path.dirname(target), { recursive: true });

    if (file.startsWith("translations/")) {
      appendFileSync(target, code);
    } else if (file.endsWith(".php") && !code.startsWith("<?php")) {
      writeFileSync(target, merge(readFileSync(target, "utf-8"), code));
    } else {
      if (existsSync(target) && readFileSync(target, "utf-8") !== code) {
        // Check the current example before the next one replaces it.
        typecheck();
      }

      writeFileSync(target, code);
    }
  }
};

try {
  run(
    root,
    `mkdir ${work}/package && tar --exclude=node_modules --exclude=generated --exclude=dist -cf - composer.json liaison frontend | tar -C ${work}/package -xf -`
  );
  run(work, "composer create-project symfony/skeleton app --no-progress");
  run(
    app,
    `composer config repositories.liaison '{"type":"path","url":"../package","options":{"symlink":false}}'
composer require basteau/symfony-liaison:@dev symfony/ux-translator symfony/security-bundle symfony/asset symfony/mime symfony/http-client --no-progress
composer require --dev phpstan/phpstan symfony/test-pack --no-progress`
  );

  for (const [framework, extension] of [
    ["react", "tsx"],
    ["svelte", "svelte"],
    ["vue", "vue"],
  ]) {
    rmSync(path.join(app, "frontend"), { force: true, recursive: true });
    run(app, `php bin/console liaison:install ${framework}`);
    follow("getting-started.md", new RegExp(`\\.(?:php|${extension})$`, "u"));
    typecheck();
  }

  // The guides build another version of the page on the front page of the repository.
  follow("../README.md");
  typecheck();

  for (const { file } of examples("../README.md")) {
    rmSync(path.join(app, file));
  }

  run(
    app,
    "pnpm --dir frontend add @tanstack/vue-query --allow-build=vue-demi && pnpm --dir frontend add -D vitest @vue/test-utils happy-dom"
  );

  for (const guide of [
    "pages.md",
    "forms.md",
    "existing-projects.md",
    "json-requests.md",
    "translations.md",
    "testing.md",
    "server-rendering.md",
  ]) {
    follow(guide);
    typecheck();
  }

  run(
    app,
    "pnpm --dir frontend run build && pnpm --dir frontend run build:ssr"
  );
  run(app, "APP_ENV=prod APP_DEBUG=0 php bin/console cache:clear");
  run(app, "php bin/phpunit --fail-on-empty-test-suite");
  run(app, "pnpm --dir frontend exec vitest run");
} catch (error) {
  process.stderr.write(`${error instanceof Error ? error.message : error}\n`);
  process.exitCode = 1;
} finally {
  if (process.argv.includes("--keep")) {
    process.stdout.write(`${app}\n`);
  } else {
    rmSync(work, { force: true, recursive: true });
  }
}
