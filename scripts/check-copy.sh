#!/usr/bin/env bash
# Exercise the quickstart in a disposable Symfony app, outside the pnpm workspace.
# Usage: check-copy.sh [Symfony version] [frontend folder] [pnpm or npm]
set -Eeuo pipefail
ui=${2:-frontend}
manager=${3:-pnpm}
trap 'printf "Quickstart failed at line %s: %s\n" "$LINENO" "$BASH_COMMAND" >&2' ERR
root=$(git rev-parse --show-toplevel)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
export COMPOSER_NO_INTERACTION=1

composer create-project "symfony/skeleton:${1:-7.4}.*" "$work/app"
cd "$work/app"
composer require symfony/twig-bundle symfony/asset-mapper symfony/asset

cat > src/Controller/LegacyController.php <<'PHP'
<?php
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LegacyController extends AbstractController
{
    #[Route('/about', name: 'about')]
    public function __invoke(): Response
    {
        return $this->render('legacy.html.twig');
    }
}
PHP
echo "{% extends 'base.html.twig' %}{% block body %}Legacy page{% endblock %}" > templates/legacy.html.twig
mkdir -p public/build
echo 'host' > public/build/main.js
echo '{"private":true}' > package.json
echo '{"include":["**/*.ts"],"exclude":["'"$ui"'","vendor","var","node_modules"]}' > tsconfig.json
echo 'export const host = true' > host.ts
echo 'export default {}' > vite.config.js
echo 'framework: { csrf_protection: { stateless_token_ids: [host_form] } }' > config/packages/host.yaml
cksum templates/base.html.twig importmap.php package.json vite.config.js public/build/main.js > ../original

cat > request.php <<'PHP'
<?php
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(__DIR__.'/.env');
$kernel = new App\Kernel('dev', true);
$request = Symfony\Component\HttpFoundation\Request::create($argv[1]);
if (isset($argv[2])) {
    $request->headers->set('X-Inertia', 'true');
    preg_match('~<script[^>]+data-page="app"[^>]*>(.*?)</script>~s', file_get_contents('../page'), $matches);
    $page = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    $request->headers->set('X-Inertia-Version', $page['version']);
}
$response = $kernel->handle($request, catch: false);
if (!$response->isOk()) {
    throw new RuntimeException((string) $response->getStatusCode());
}
echo $response->getContent();
PHP
# Flex may have warmed the dev container in the same second we created the controller.
# Force a cold boot in this disposable app so the route cache includes the new class.
rm -rf "$work/app/var/cache/dev"
php -d display_errors=stderr request.php /about > ../before
grep -q 'Legacy page' ../before

# Copy tracked working files so this check also covers uncommitted edits.
(cd "$root" && git ls-files -z liaison frontend | tar -cf - --null -T -) | tar -xk
[ "$ui" = frontend ] || mv frontend "$ui"
composer require symfony/security-csrf symfony/serializer-pack symfony/validator symfony/type-info
php <<'PHP'
<?php
$composer = json_decode(file_get_contents('composer.json'), flags: JSON_THROW_ON_ERROR);
$composer->autoload->{'psr-4'}->{'Kuleuven\\Liaison\\'} = 'liaison/src/';
file_put_contents('composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
PHP
composer dump-autoload
php <<'PHP'
<?php
$bundles = require 'config/bundles.php';
$bundles[Kuleuven\Liaison\LiaisonBundle::class] = ['all' => true];
file_put_contents('config/bundles.php', '<?php return '.var_export($bundles, true).';');
PHP
[ "$ui" = frontend ] || echo "liaison: { frontend_dir: $ui }" > config/packages/liaison.yaml
sed -n '/^<?php$/,/^```$/p' "$root/docs/getting-started.md" | sed '$d' > src/Controller/LiaisonDemoController.php
sed -n '/^<script setup/,/^```$/p' "$root/docs/getting-started.md" | sed '$d' > "$ui/pages/About.vue"
rm -rf "$work/app/var/cache/dev"
php bin/console router:match /liaison-demo
php bin/console debug:config framework csrf_protection > ../csrf
grep -q 'host_form' ../csrf
if grep -q 'liaison' ../csrf; then
    echo "Liaison changed the host CSRF configuration" >&2
    exit 1
fi
php -d display_errors=stderr request.php /about > ../after
cmp ../before ../after
(
    cd "$ui"
    if [ "$manager" = pnpm ]; then
        pnpm install --no-frozen-lockfile
    else
        "$manager" install
    fi
    node_modules/.bin/tsc --noEmit --project ../tsconfig.json
    "$manager" run build
    touch ../public/liaison/stale.js
    "$manager" run build
    test ! -e ../public/liaison/stale.js
    "$manager" run typecheck
    "$manager" run build:ssr
    test -f generated/App/Controller/LiaisonDemoController.ts
    test ! -f generated/App/Controller/LegacyController.ts
)
php -d display_errors=stderr request.php /liaison-demo > ../page
grep -q 'name="liaison-csrf" content="liaison-csrf"' ../page
grep -q 'src="/liaison/liaison-' ../page
php -d display_errors=stderr request.php /liaison-demo visit > ../visit
grep -q '"component":"About"' ../visit
grep -q '"name":"Ada"' ../visit
php -d display_errors=stderr request.php /about > ../after
cmp ../before ../after
cksum templates/base.html.twig importmap.php package.json vite.config.js public/build/main.js | cmp ../original -
# Exercise DTO discovery without the workspace's development dependencies.
mkdir -p src/Dto/Frontend
cp "$root/fixtures/app/src/Dto/Frontend/ProjectView.php" src/Dto/Frontend/
cp "$root/fixtures/app/src/Dto/SearchResults.php" src/Dto/
mkdir -p modules/Catalog/UI/Pages
echo '<template><p>Catalog module</p></template>' > modules/Catalog/UI/Pages/Show.vue
echo "liaison: { frontend_dir: $ui, dto_dirs: [src/Dto], page_dirs: [$ui/pages, 'modules/*/UI/Pages'] }" > config/packages/liaison.yaml
php bin/console cache:clear --env=prod --no-debug
php bin/console liaison:generate --env=prod --no-debug
grep -Fq 'items: ProjectView[]' "$ui/generated/App/Dto/SearchResults.ts"
# A module page is named after the folder that the * matched.
(cd "$ui" && "$manager" run build:ssr)
LIAISON_SSR_PORT=13715 node "$ui/dist/ssr.js" &
ssr=$!
trap 'kill "$ssr"; rm -rf "$work"' EXIT
curl --silent --retry 20 --retry-connrefused --retry-delay 1 --json \
    '{"component":"Catalog/Show","url":"/","version":"","props":{"errors":{},"liaison":{"locale":"en"}}}' \
    http://127.0.0.1:13715/render | grep -q 'Catalog module'
