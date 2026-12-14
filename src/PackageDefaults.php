<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use LogicException;
use stdClass;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal Merge only the starter sections, preserving host objects and conditional imports. */
final class PackageDefaults
{
    private const PREVIOUS_GENERATE = 'php bin/console ux:router:warm-cache && php bin/console ux:translator:warm-cache && php bin/console liaison:generate';

    /** @param array<string, array<string, string>> $defaults */
    public static function merge(stdClass $app, array $defaults, SymfonyStyle $io): void
    {
        $sections = [];
        foreach (array_keys($defaults) as $key) {
            $section = $app->{$key} ?? new stdClass();
            if (!$section instanceof stdClass) {
                throw new LogicException("Expected an object in package.json: $key.");
            }
            $sections[$key] = get_object_vars($section);
        }
        foreach ([
            '#liaison/api' => './frontend/generated/api.ts',
            '#liaison/types' => './frontend/generated/contracts.ts',
        ] as $alias => $previous) {
            if (($sections['imports'][$alias] ?? null) === $previous) {
                unset($sections['imports'][$alias]);
            } elseif (array_key_exists($alias, $sections['imports'])) {
                $io->warning("Conflict: kept custom imports.$alias. Remove or migrate this alias before generation.");
            }
        }
        if (($sections['scripts']['generate'] ?? null) === self::PREVIOUS_GENERATE) {
            $sections['scripts']['generate'] = $defaults['scripts']['generate'];
        }
        $installed = $sections['dependencies'] + $sections['devDependencies'];
        foreach ($defaults as $section => $entries) {
            if (in_array($section, ['dependencies', 'devDependencies'], true)) {
                $entries = array_diff_key($entries, $installed);
            }
            foreach (array_intersect_key($entries, $sections[$section]) as $key => $value) {
                if ($sections[$section][$key] !== $value) {
                    $io->warning("Kept $section.$key. Liaison expects $value");
                }
            }
            $app->{$section} = (object) ($sections[$section] + $entries);
        }
    }
}
