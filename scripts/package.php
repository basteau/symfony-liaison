<?php

declare(strict_types=1);

// Build outside the checkout. The optional smoke test installs these exact files.
function run(string $directory, string ...$command): string
{
    $process = proc_open($command, [STDIN, ['pipe', 'w'], STDERR], $pipes, $directory);
    if (!is_resource($process)) {
        throw new RuntimeException("Cannot start $command[0].");
    }
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    echo $output;
    if (proc_close($process) !== 0 || $output === false) {
        throw new RuntimeException('Failed to run '.implode(' ', $command));
    }

    return $output;
}

function extractZip(string $archive, string $destination): void
{
    $zip = new ZipArchive();
    if ($zip->open($archive) !== true || !$zip->extractTo($destination)) {
        throw new RuntimeException("Cannot extract $archive.");
    }
    $zip->close();
}

/** @return array<string, mixed> */
function manifest(string $path): array
{
    return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

$root = dirname(__DIR__);
$git = ['git', '--no-optional-locks'];
if (!file_exists("$root/.git") && is_dir("$root/.liaison-git")) {
    $git[] = '--git-dir=.liaison-git';
}

// Check the files shipped by git archive, the Vue package and the smoke-test app.
$changes = run($root, ...[
    ...$git, 'status', '--porcelain', '--', ':(attr:!export-ignore)', 'packages/vue', 'fixtures/app',
]);
if ($changes !== '') {
    fwrite(STDERR, "Commit or set aside changes to the packages and fixture before packaging HEAD.\n");
    exit(1);
}
$out = sys_get_temp_dir().'/liaison-'.bin2hex(random_bytes(6));
if (!mkdir($out, 0700)) {
    throw new RuntimeException("Cannot create $out.");
}
echo "Local packages in $out\n";
run($root, ...[...$git, 'archive', '--format=zip', "--output=$out/bundle.zip", 'HEAD']);
run($root, 'pnpm', '--dir', 'packages/vue', 'pack', '--pack-destination', $out);

$bundle = manifest("$root/composer.json")['name'];
$frontend = manifest("$root/packages/vue/package.json");
$vue = $frontend['name'];
$tarballs = glob("$out/*.tgz") ?: [];
if (count($tarballs) !== 1) {
    throw new RuntimeException('Expected exactly one frontend tarball.');
}
$tarball = $tarballs[0];
$package = new PharData($tarball);
$npm = manifest("phar://$tarball/package/package.json");
$version = $npm['version'];
if ($npm['name'] !== $vue || $version !== $frontend['version']) {
    throw new RuntimeException('Unexpected npm package name or version.');
}
foreach ($npm['exports'] as $entry) {
    foreach (['types', 'import'] as $field) {
        $file = 'package/'.substr($entry[$field], 2);
        if (!isset($package[$file])) {
            throw new RuntimeException("Missing npm export $file.");
        }
    }
}

extractZip("$out/bundle.zip", "$out/bundle");
$composer = manifest("$out/bundle/composer.json");
if ($composer['name'] !== $bundle || isset($composer['version']) || !is_file("$out/bundle/src/LiaisonBundle.php")) {
    throw new RuntimeException('Invalid bundle archive. Check the Composer name, class and version policy.');
}
foreach (['fixtures', 'packages', 'scripts', 'tests', 'vendor', 'node_modules'] as $path) {
    if (file_exists("$out/bundle/$path")) {
        throw new RuntimeException("Unexpected PHP archive entry $path.");
    }
}
if (!in_array('--test', $argv, true)) {
    exit(0);
}

// Export only committed fixture sources, without local caches, generated code or package links.
$app = "$out/app";
run($root, ...[...$git, 'archive', '--format=zip', "--output=$out/fixture.zip", 'HEAD:fixtures/app']);
extractZip("$out/fixture.zip", $app);
if (is_file("$app/composer.lock")) {
    unlink("$app/composer.lock");
}
$php = manifest("$app/composer.json");
$php['repositories'] = [[
    'type' => 'path',
    'url' => '../bundle',
    'options' => ['symlink' => false, 'versions' => [$bundle => $version]],
]];
$php['require'][$bundle] = $version;
$js = manifest("$app/package.json");
$js['dependencies'][$vue] = 'file:../'.basename($tarball);
file_put_contents("$app/composer.json", json_encode($php, JSON_THROW_ON_ERROR));
file_put_contents("$app/package.json", json_encode($js, JSON_THROW_ON_ERROR));

run($app, 'composer', 'install', '--no-interaction');
run($app, 'pnpm', 'install', '--no-frozen-lockfile');
run($app, 'pnpm', 'run', 'build');
run($app, 'pnpm', 'run', 'build:ssr');
run($app, 'pnpm', 'run', 'typecheck');
run($app, PHP_BINARY, 'vendor/bin/phpunit');
run($app, 'composer', 'install', '--no-dev', '--no-interaction');
run($app, PHP_BINARY, 'bin/console', 'cache:warmup', '--env=prod', '--no-debug');
echo "Verified both packages at $version.\n";
