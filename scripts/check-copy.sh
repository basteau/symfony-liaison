#!/usr/bin/env bash
# pnpm run test:copy [8.2 web react] — exercise a consumer outside the workspace.
set -Eeuo pipefail
trap 'printf "Quickstart failed at line %s: %s\n" "$LINENO" "$BASH_COMMAND" >&2' ERR
branch=${1:-7.4}
ui=frontend
case ${2:-frontend} in
    frontend) ;;
    web) ui=ui/web ;;
    *) echo 'Expected frontend or web' >&2; exit 2 ;;
esac
framework=${3:-vue}
case $framework in
    vue) page=Show.vue; entry=app.ts; plugin="import plugin from '@vitejs/plugin-vue';" ;;
    react) page=Show.tsx; entry=app.tsx; plugin="import plugin from '@vitejs/plugin-react';" ;;
    svelte) page=Show.svelte; entry=app.ts; plugin="import { svelte as plugin } from '@sveltejs/vite-plugin-svelte';" ;;
    *) echo 'Expected vue, react or svelte' >&2; exit 2 ;;
esac
root=$(git rev-parse --show-toplevel)
work=$(mktemp -d)
trap 'for pid in ${ssr:-} ${web:-}; do kill "$pid" 2>/dev/null || true; done; rm -rf "$work"' EXIT
export COMPOSER_NO_INTERACTION=1

# Mirror only distribution inputs: never resolve peers or PHPStan from the checkout.
mkdir "$work/package"
tar -C "$root" --exclude=node_modules --exclude=generated --exclude=dist -cf - composer.json liaison frontend |
    tar -C "$work/package" -xf -
composer create-project "symfony/skeleton:$branch.*" "$work/app" --no-progress
cd "$work/app"
composer require symfony/twig-bundle --no-progress

# Flex recipes run during require, before liaison:install can protect host files.
cat > templates/base.html.twig <<'TWIG'
{% block stylesheets %}{% endblock %}
{% block javascripts %}
    <script src="/owned.js"></script>
{% endblock %}
TWIG
cat > config/routes/host.yaml <<'YAML'
host:
    path: /host
    controller: Symfony\Bundle\FrameworkBundle\Controller\TemplateController
    defaults: { template: base.html.twig }
YAML
render_host() {
    php -d display_errors=stderr <<'PHP'
<?php
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(__DIR__.'/.env');
$kernel = new App\Kernel('dev', true);
$response = $kernel->handle(Symfony\Component\HttpFoundation\Request::create('/host'), catch: false);
if (!$response->isOk() || !str_contains($response->getContent(), '/owned.js')) {
    throw new RuntimeException('Expected the existing Twig page.');
}
echo $response->getContent();
PHP
}
cp templates/base.html.twig ../base.html.twig
render_host > ../before.html
composer config repositories.liaison '{"type":"path","url":"../package","options":{"symlink":false}}'
composer require 'basteau/symfony-liaison:@dev' --no-progress
render_host > ../after.html
diff -u ../base.html.twig templates/base.html.twig
diff -u ../before.html ../after.html
composer require --dev 'phpstan/phpstan:^2.4.1' --no-progress
port=$(php -r 'echo explode(":", stream_socket_get_name(stream_socket_server("tcp://127.0.0.1:0"), false))[1];')
if [[ $ui == ui/web ]]; then
    composer require symfony/http-client --no-progress
fi
php -r 'require "vendor/autoload.php"; echo Symfony\Component\HttpKernel\Kernel::VERSION;' | grep -F "$branch."
php <<'PHP'
<?php
$bundles = require 'config/bundles.php';
if (!isset($bundles[Basteau\Liaison\LiaisonBundle::class])) {
    $bundles[Basteau\Liaison\LiaisonBundle::class] = ['all' => true];
    file_put_contents('config/bundles.php', '<?php return '.var_export($bundles, true).';');
}
PHP

mkdir -p public/build public/liaison modules/Catalog/UI/Pages
echo 'host' > public/build/main.js
echo 'host' > public/liaison/host.js
echo '{"private":true}' > package.json
echo '{"files":["host.ts"]}' > tsconfig.json
echo 'console.log("existing host entry")' > host.ts
echo 'export default {}' > vite.config.js
if [[ $ui == frontend ]]; then
    # A host-owned root build alongside the standalone frontend. Use the shipped dependency versions.
    FRAMEWORK=$framework node --input-type=commonjs <<'JS'
const { dependencies, devDependencies } = require(`./vendor/basteau/symfony-liaison/frontend/${process.env.FRAMEWORK}/package.json`);
require('node:fs').writeFileSync('package.json', JSON.stringify({
    ...require('./package.json'), type: 'module', dependencies, devDependencies,
    scripts: { generate: 'php bin/console liaison:generate', build: 'node --run generate && vite build' },
}));
JS
    cat > vite.config.js <<JS
import symfony from '@symfony/reprise/vite';
$plugin
import { liaison } from './vendor/basteau/symfony-liaison/frontend/runtime/vite.ts';

export default {
    base: '/shared/',
    build: { assetsDir: '.', emptyOutDir: false },
    plugins: [
        symfony({ outputPath: 'public/shared', publicPath: '/shared/' }),
        plugin(),
        liaison({ projectDir: '.', generatedDir: 'frontend/generated' }),
    ],
    input: { host: './host.ts', liaison: './frontend/$entry' },
};
JS
fi
cat > config/packages/liaison.yaml <<YAML
liaison:
    frontend_dir: $ui
    page_dirs: [$ui/pages, 'modules/*/UI/Pages']
YAML
if [[ $ui == ui/web ]]; then
    printf '    ssr:\n        url: "http://127.0.0.1:%s"\n' "$port" >> config/packages/liaison.yaml
fi
# Vue resolves defineProps imports from the nearest tsconfig to the external SFC.
printf '{"extends":"../%s/tsconfig.json"}\n' "$ui" > modules/tsconfig.json
case $framework in
    vue) cat > "modules/Catalog/UI/Pages/$page" <<'VUE'
<script setup lang="ts">
import * as Projects from '#liaison/App/Controller/ProjectsController';
import type { Props } from '#liaison/pages/Catalog/Show';
const { id } = defineProps<Props>();
</script>
<template><a :href="Projects.show({ id }).url">Catalog module: {{ name }}</a></template>
VUE
    ;;
    react) cat > "modules/Catalog/UI/Pages/$page" <<'TSX'
import * as Projects from '#liaison/App/Controller/ProjectsController';
import type { Props } from '#liaison/pages/Catalog/Show';

export default function Show({ id, name }: Props) {
  return <a href={Projects.show({ id }).url}>{`Catalog module: ${name}`}</a>;
}
TSX
    ;;
    svelte) cat > "modules/Catalog/UI/Pages/$page" <<'SVELTE'
<script lang="ts">
import * as Projects from '#liaison/App/Controller/ProjectsController';
import type { Props } from '#liaison/pages/Catalog/Show';
const { id, name }: Props = $props();
</script>
<a href={Projects.show({ id }).url}>Catalog module: {name}</a>
SVELTE
    ;;
esac
cat > src/Controller/ProjectsController.php <<'PHP'
<?php
namespace App\Controller;

use Basteau\Liaison\Liaison;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectsController
{
    #[Route('/upload/{id}', name: 'upload', defaults: ['_liaison' => true], methods: ['POST'], format: 'json')]
    public function upload(
        string $id,
        #[MapQueryParameter] bool $notify,
        #[MapRequestPayload] Draft $input,
        #[MapUploadedFile(name: 'photo')] ?UploadedFile $cover,
    ): Draft
    {
        if ($id !== '42' || !$notify) {
            throw new \LogicException('Expected the path and query alongside the multipart payload.');
        }
        return new Draft($input->active, $input->count, $cover?->getContent());
    }

    #[Route('/catalog/{id}', name: 'catalog', defaults: ['_liaison' => true], methods: ['GET'])]
    public function show(string $id, Liaison $liaison): Response
    {
        return $liaison->render('Catalog/Show', ['id' => $id, 'name' => 'Ada']);
    }
}
PHP
cat > src/Controller/Draft.php <<'PHP'
<?php
namespace App\Controller;
final readonly class Draft
{
    public function __construct(public bool $active, public int $count, public ?string $contents = null) {}
}
PHP
sha256sum composer.{json,lock} config/{bundles.php,routes.yaml,packages/liaison.yaml} templates/base.html.twig \
    package.json tsconfig.json host.ts vite.config.js public/build/main.js public/liaison/host.js \
    modules/tsconfig.json "modules/Catalog/UI/Pages/$page" src/Controller/ProjectsController.php > ../host
rm -rf var/cache/dev
php bin/console liaison:install "$framework"
php bin/console liaison:install "$framework" > ../rerun
if grep -E 'Created |Preserved ' ../rerun; then exit 1; fi
echo '// host customization' >> "$ui/$entry"
sha256sum "$ui/$entry" >> ../host
php bin/console liaison:install "$framework" > ../conflict
grep -Fq "+++ $ui/$entry" ../conflict
sha256sum --check ../host

export APP_ENV=prod APP_DEBUG=0
if [[ $ui == frontend ]]; then
    # Build from the root alone, without frontend/node_modules or pre-generated sources.
    pnpm install --no-frozen-lockfile
    pnpm run build
    test -s frontend/generated/runtime/index.ts
    test ! -e generated
    test ! -e public/liaison/entrypoints.json
    grep -q 'shared/host-' public/shared/entrypoints.json
    grep -q 'shared/liaison-' public/shared/entrypoints.json
    grep -q 'existing host entry' public/shared/host-*.js
    sha256sum public/shared/*.* >> ../host
    rm -rf node_modules frontend/generated
fi
pnpm --dir "$ui" install --no-frozen-lockfile
pnpm --dir "$ui" run build
test -s public/liaison/entrypoints.json
test -s "$ui/generated/App/Controller/ProjectsController.js"
test ! -e "$ui/generated/translations.ts"
grep -q 'name:' "$ui/generated/pages/Catalog/Show.d.ts"
pnpm --dir "$ui" run build:ssr
test -s "$ui/dist/ssr/ssr.js"

# Deploy the built assets with a fresh production vendor tree, without generation.
rm -rf vendor var/cache "$ui/node_modules" "$ui/generated"
composer install --no-dev --no-progress --optimize-autoloader
test ! -e vendor/bin/phpstan
test ! -e vendor/basteau/symfony-liaison/frontend/node_modules
sha256sum --check ../host
LIAISON_SSR_PORT=$port node "$ui/dist/ssr/ssr.js" &
ssr=$!
curl --fail --silent --retry 10 --retry-connrefused --retry-delay 1 "http://127.0.0.1:$port/health" > /dev/null
php bin/console liaison:doctor
http_port=$(php -r 'echo explode(":", stream_socket_get_name(stream_socket_server("tcp://127.0.0.1:0"), false))[1];')
origin="http://127.0.0.1:$http_port"
php -S "127.0.0.1:$http_port" -t public > ../http.log 2>&1 &
web=$!
printf 'image' > ../cover.txt
for expected in null '"image"'; do
    parts=(--json '{"active":false,"count":0}')
    if [[ $expected != null ]]; then parts=(-F active=0 -F count=0 -F 'photo=@../cover.txt'); fi
    curl -fsS --retry 5 --retry-connrefused -H "Origin: $origin" -H 'X-CSRF-Token: liaison-csrf' \
        "${parts[@]}" "$origin/upload/42?notify=1" | \
        php -r 'if (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) !== ["active" => false, "count" => 0, "contents" => json_decode($argv[1])]) exit(1);' "$expected"
done
php <<'PHP'
<?php
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(__DIR__.'/.env');
$kernel = new App\Kernel('prod', false);
$response = $kernel->handle(Symfony\Component\HttpFoundation\Request::create('/catalog/42'), catch: false);
if (!$response->isOk() || !preg_match('~<script[^>]+data-page="app"[^>]*>(.*?)</script>~s', $response->getContent(), $matches)) {
    throw new RuntimeException('Expected the production Inertia page.');
}
if (!$response->headers->hasCacheControlDirective('no-store') || !in_array('X-Inertia', $response->getVary(), true)) {
    throw new RuntimeException('The production response must not be shared between visits.');
}
$page = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
if ($page['props']['name'] !== 'Ada' || !str_starts_with($page['version'], hash_file('sha256', 'public/liaison/entrypoints.json').':')) {
    throw new RuntimeException('Expected the current props and production asset version.');
}
file_put_contents('../page.json', $matches[1]);
file_put_contents('../page.html', $response->getContent());
PHP
grep -q 'src="/liaison/liaison-' ../page.html
if [[ $ui == ui/web ]]; then
    grep -q 'Catalog module: Ada' ../page.html
    grep -q 'href="/catalog/42"' ../page.html
    # Change the fingerprint without invalidating the JSON or restarting node.
    printf '\n' >> public/liaison/entrypoints.json
    if php bin/console liaison:doctor > ../doctor.log 2>&1; then
        echo 'Doctor accepted a stale renderer' >&2
        exit 1
    fi
    grep -q 'SSR build mismatch' ../doctor.log
else
    grep -q '<div id="app"></div>' ../page.html
    curl --fail --silent --show-error --json @../page.json "http://127.0.0.1:$port/render" | grep -q 'Catalog module: Ada'
fi
# A process manager's stop signal must end the renderer cleanly.
kill "$ssr"
wait "$ssr"
