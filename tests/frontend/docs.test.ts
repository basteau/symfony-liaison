import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

import { describe, expect, it } from "vitest";

const root = fileURLToPath(new URL("../../", import.meta.url));

const git = (...args: string[]) =>
  execFileSync("git", args, { cwd: root, maxBuffer: 2 ** 26 });

const read = (file: string) => readFileSync(path.join(root, file), "utf-8");

const anchors = (markdown: string) =>
  [...markdown.matchAll(/^#+ (?<heading>.+)$/gmu)].map(({ groups }) =>
    (groups?.heading ?? "")
      .toLowerCase()
      .replaceAll(/[^\p{L}\p{N}\-_ ]/gu, "")
      .replaceAll(" ", "-")
  );

describe("documentation", () => {
  it("resolves every relative documentation link inside the composer package", () => {
    // Composer installs what git archives, so export-ignore decides which targets exist.
    const tree = git("write-tree").toString().trim();
    const archive = git("archive", "--worktree-attributes", tree);

    const shipped = execFileSync("tar", ["-t"], { input: archive })
      .toString()
      .split("\n")
      .map((file) => file.replace(/\/$/u, ""));

    const pages = shipped.filter((file) => file.endsWith(".md"));

    const broken = pages.flatMap((page) => {
      const prose = read(page).replaceAll(/^```.*?^```|`[^`\n]+`/gmsu, "");

      const links = prose.matchAll(
        /\]\((?!https?:)(?<file>[^)#]*)#?(?<anchor>[^)]*)\)/gu
      );

      return [...links].flatMap(([link, file, anchor]) => {
        const target = file
          ? path.join(path.dirname(page), file).replace(/\/$/u, "")
          : page;

        const resolves =
          shipped.includes(target) &&
          (!anchor || anchors(read(target)).includes(anchor));

        return resolves ? [] : [`${page}: ${link}`];
      });
    });

    expect(pages).toContain("docs/getting-started.md");
    expect(broken).toStrictEqual([]);
  });
});
