<?php

declare(strict_types=1);

namespace Basteau\Liaison;

use Composer\InstalledVersions;

/** @internal What liaison:install adds for server rendering. */
final readonly class SsrSetup
{
    private const CONFIG = 'config/packages/liaison.yaml';

    private const COMPOSE = <<<'YAML'
        services:
          app:
            networks: [default, rendering]
          ssr:
            build:
              context: .
              dockerfile: Dockerfile.ssr
            environment:
              LIAISON_SSR_HOST: 0.0.0.0
            networks: [rendering]
            restart: unless-stopped
        networks:
          rendering:
            internal: true

        YAML;

    public function __construct(
        private string $projectDir,
        private string $frontend,
        private bool $docker,
    ) {}

    /** @return array<string, string> */
    public function files(): array
    {
        $files = [];
        // An existing configuration needs these lines added, not a replacement.
        if (!is_file($this->projectDir . '/' . self::CONFIG)) {
            $files[self::CONFIG] = $this->config();
        }
        if ($this->docker) {
            $files['Dockerfile.ssr'] = $this->dockerfile();
        }

        return $files;
    }

    /** @return list<string> The steps that remain after the files are written. */
    public function steps(): array
    {
        $steps = [];
        $config = $this->projectDir . '/' . self::CONFIG;
        if (!is_file($config) || file_get_contents($config) !== $this->config()) {
            $steps = ['Merge this into ' . self::CONFIG . ':', '', $this->config()];
        }
        if ($this->docker) {
            $steps = [
                ...$steps,
                'Merge this into the compose file you use in production. Replace app with the name of your PHP service:',
                '',
                self::COMPOSE,
            ];
        }
        // Production doesn't install a development dependency.
        if (!InstalledVersions::isInstalled('symfony/http-client', false)) {
            $steps = [
                ...$steps,
                'Install the HTTP client that calls the renderer:',
                'composer require symfony/http-client',
                '',
            ];
        }

        return [
            ...$steps,
            'To build and start the renderer, and to protect forms until hydration, follow',
            'vendor/basteau/symfony-liaison/docs/server-rendering.md',
            '',
        ];
    }

    private function config(): string
    {
        $ssr = $this->docker ? "{ url: 'http://ssr:13714' }" : 'true';

        return "when@prod:\n    liaison:\n        ssr: $ssr\n";
    }

    private function dockerfile(): string
    {
        // The JSON form of COPY accepts a frontend directory with spaces.
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
        $manifest = json_encode([$this->frontend . '/package.json', './'], $flags);
        $renderer = json_encode([$this->frontend . '/dist/ssr/', './dist/ssr/'], $flags);

        return <<<DOCKERFILE
            FROM node:24-alpine
            WORKDIR /app
            COPY $manifest
            COPY $renderer
            USER node
            CMD ["node", "dist/ssr/ssr.js"]

            DOCKERFILE;
    }
}
