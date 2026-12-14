<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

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
        if ($target === $this->path)
            return $export;
        $relative = substr(Path::makeRelative('/' . $target, '/' . dirname($this->path)), 0, -3);
        if (!str_starts_with($relative, '../'))
            $relative = './' . $relative;
        $limit = count($this->imports) + 3;
        for ($i = 1; $i <= $limit; ++$i) {
            $alias = $i === 1 ? $export : $export . '_' . $i;
            if ($alias === $this->local || $alias === $this->local . 'Input')
                continue;
            $symbol = $alias === $export ? $export : "$export as $alias";
            $import = "import type { $symbol } from '$relative'";
            if (!isset($this->imports[$alias]) || $this->imports[$alias] === $import) {
                $this->imports[$alias] = $import;
                return $alias;
            }
        }
        throw new LogicException("Cannot import $export from $target into $this->path.");
    }

    public function imports(): string
    {
        ksort($this->imports);
        return $this->imports ? implode("\n", $this->imports) . "\n" : '';
    }
}
