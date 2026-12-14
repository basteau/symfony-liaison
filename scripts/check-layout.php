<?php

declare(strict_types=1);

// Reuse the isolated fixture and its installed packages, replacing only its UI and dev probe.
function checkLayout(string $app, string $vue, string $tarball): void
{
    rename("$app/vite.config.ts", "$app/original-vite.ts");
    rename("$app/frontend", "$app/original-frontend");
    file_put_contents("$app/package.json", json_encode([
        'private' => true,
        'type' => 'module',
        'dependencies' => [$vue => "file:../$tarball"],
    ], JSON_THROW_ON_ERROR));
    file_put_contents("$app/config/packages/zz_layout.yaml", <<<'YAML'
        liaison:
          frontend_dir: assets/web
          generated_dir: assets/contracts
          page_dirs:
            '*': assets/web/screens
            Catalog: modules/Catalog/UI/Pages
          dto_dirs: [modules/Catalog/UI/View]
          namespaces:
            '*': App
            Catalog: 'Company\Catalog'
        ux_translator:
          dump_directory: '%kernel.project_dir%/assets/contracts/translations'
        YAML);
    mkdir("$app/modules/Catalog/UI/View", 0755, true);
    mkdir("$app/modules/Catalog/UI/Pages");
    file_put_contents("$app/modules/Catalog/UI/View/Item.php", <<<'PHP'
        <?php
        namespace Company\Catalog\UI\View;
        final readonly class Item { public function __construct(public string $name) {} }
        PHP);
    file_put_contents("$app/modules/Catalog/UI/BrowseController.php", <<<'PHP'
        <?php
        namespace Company\Catalog\UI;
        use Symfony\Component\HttpFoundation\Response;
        final class BrowseController { public function __invoke(): Response { return new Response(); } }
        PHP);
    file_put_contents("$app/config/routes/migration_probe.yaml", <<<'YAML'
        when@dev:
          catalog:
            path: /catalog
            controller: Company\Catalog\UI\BrowseController
            methods: [GET]
            defaults: { _liaison: true }
            options: { expose: true }
        YAML);
    file_put_contents("$app/modules/Catalog/UI/Pages/Show.vue", <<<'VUE'
        <script setup lang="ts">
        import { useRouter } from '#liaison'
        import browse from '#liaison/Catalog/UI/BrowseController'
        import type { Item } from '#liaison/Catalog/UI/View/Item'
        defineProps<{ item: Item }>()
        const { path } = useRouter()
        </script>
        <template><a :href="path(browse)">{{ item.name }}</a></template>
        VUE);
    /** @var array{autoload-dev:array{psr-4:array<string,string>},...} $composer */
    $composer = manifest("$app/composer.json");
    $composer['autoload-dev']['psr-4']['Company\\Catalog\\'] = 'modules/Catalog/';
    file_put_contents("$app/composer.json", json_encode($composer, JSON_THROW_ON_ERROR));
    run($app, 'composer', 'dump-autoload');
    run($app, PHP_BINARY, 'bin/console', 'cache:clear');
    run($app, PHP_BINARY, 'bin/console', 'liaison:install');
    $first = file_get_contents("$app/package.json");
    run($app, PHP_BINARY, 'bin/console', 'liaison:install');
    if ($first !== file_get_contents("$app/package.json") || is_dir("$app/frontend")) {
        throw new RuntimeException('Repeated installation changed the package or recreated the default frontend.');
    }
    run($app, 'pnpm', 'install', '--no-frozen-lockfile');
    run($app, 'pnpm', 'run', 'build');
    run($app, 'pnpm', 'run', 'typecheck');
    run($app, 'pnpm', 'run', 'build:ssr');
    run($app, 'node', '--input-type=module', '-e', <<<'JS'
        import { readdirSync, readFileSync } from 'node:fs';
        for (const dir of ['public/build', 'var/ssr']) {
          const files = readdirSync(dir, {recursive: true}).filter(f => f.endsWith('.js'));
          if (!files.some(f => readFileSync(`${dir}/${f}`, 'utf8').includes('/catalog'))) {
            throw new Error(`Missing Catalog page in ${dir}`);
          }
        }
        JS);
}
