<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;
use Symfony\Component\Filesystem\Path;

/** @internal Resolve references in the scope of one TypeScript file. */
final class TypeModule
{
    private const RESERVED = 'arguments await break case catch class const continue debugger default delete do else enum eval export extends false finally for function if implements import in instanceof interface let new null package private protected public return static super switch this throw true try typeof var void while with yield';

    /** @var array<string, string> */
    private array $imports = [];

    public function __construct(
        public readonly string $path,
        private readonly string $local,
    ) {}

    /** @param ?string $location PHP source that "go to definition" opens for this member. */
    public static function field(string $name, string $type, bool $optional = false, ?string $location = null): string
    {
        $key = preg_match('/^[a-zA-Z_]\w*$/D', $name) ? $name : json_encode($name, JSON_THROW_ON_ERROR);

        // TypeScript resolves a position without a mark to the next one, so close the member as well.
        $mark = DeclarationMap::mark($location);

        return $mark . $key . ($optional ? '?: ' : ': ') . $type . $mark;
    }

    public static function checkExport(string $name, string $location): void
    {
        if (
            !preg_match('/^[a-zA-Z_$][a-zA-Z0-9_$]*$/D', $name) || in_array($name, explode(' ', self::RESERVED), true)
        ) {
            throw new LogicException("Invalid TypeScript export '$name' at $location.");
        }
    }

    public function reference(string $target, string $export): string
    {
        if ($target === $this->path) {
            return $export;
        }
        $relative = substr(Path::makeRelative('/' . $target, '/' . dirname($this->path)), 0, -5);
        if (!str_starts_with($relative, '../')) {
            $relative = './' . $relative;
        }
        $alias = $export;
        $suffix = 2;
        while (true) {
            $symbol = $alias === $export ? $export : "$export as $alias";
            $import = "import type { $symbol } from '$relative'";
            $local = preg_match("~^$this->local(?:Input|\d*)$~D", $alias) === 1;
            if (!$local && (!isset($this->imports[$alias]) || $this->imports[$alias] === $import)) {
                break;
            }
            $alias = $export . '_' . $suffix++;
        }
        $this->imports[$alias] = $import;
        return $alias;
    }

    public function imports(): string
    {
        ksort($this->imports);
        return $this->imports ? implode("\n", $this->imports) . "\n" : '';
    }
}
