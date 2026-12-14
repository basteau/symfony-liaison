<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/** @internal Apply the host layout to the starter without editing existing files. */
final readonly class Starter
{
    public const string DIRECTORY = __DIR__ . '/../install';

    public function __construct(
        private ProjectLayout $layout,
        private Filesystem $fs,
    ) {}

    public function render(string $path): string
    {
        $source = $this->fs->readFile(self::DIRECTORY . '/' . $path);
        $frontend = $this->layout->frontend;
        if ($path === 'frontend/tsconfig.json') {
            $includes = ['**/*.ts', '**/*.vue', Path::makeRelative('/vite.config.mts', '/' . $frontend)];
            foreach ($this->layout->pages as $pageDir) {
                if (!str_starts_with($pageDir, $frontend . '/')) {
                    $includes[] = Path::makeRelative('/' . $pageDir, '/' . $frontend) . '/**/*.vue';
                }
            }
            $config = json_decode($source, true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($config)) {
                throw new \LogicException('Invalid starter tsconfig.json.');
            }
            $config['include'] = $includes;
            return json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        }
        return strtr($source, [
            'frontend/generated' => $this->layout->generated,
            './frontend/app.ts' => "./$frontend/app.ts",
            '/generated/' => '/' . basename($this->layout->generated) . '/',
        ]);
    }
}
