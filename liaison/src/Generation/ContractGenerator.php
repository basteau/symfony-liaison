<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\ProjectLayout;
use LogicException;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactoryInterface;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

/** @internal Validate the complete output before any file is written. */
final class ContractGenerator
{
    /** @var list<string> */
    public array $diagnostics = [];

    public function __construct(
        private readonly ProjectLayout $layout = new ProjectLayout(),
        private readonly string $projectDir = '',
        private readonly ClassMetadataFactoryInterface $metadata = new ClassMetadataFactory(new AttributeLoader()),
        private readonly ?NameConverterInterface $names = null,
    ) {}

    /** @return array<string, string> */
    public function generate(RouteCollection $routes, string $defaultLocale = 'en'): array
    {
        $root = $this->projectDir ?: (string) getcwd();
        $types = new TypeScript(
            $root,
            new DtoFields($this->metadata),
            $this->names ?? new MetadataAwareNameConverter($this->metadata),
        );
        foreach ($this->layout->dtos as $dir) {
            foreach (Source::dtos($root, $dir) as $class) {
                $types->dto($class);
            }
        }
        $emitter = new EndpointEmitter($root);
        $files = $this->runtime($defaultLocale);
        self::add($files, $emitter->emit((new Discovery())->discover($routes), $types));
        $this->diagnostics = $emitter->diagnostics;
        if ($types->problems) {
            throw new LogicException(
                "Cannot generate these types:\n- " . implode("\n- ", array_unique($types->problems)),
            );
        }
        self::add($files, $types->modules());
        ksort($files);
        return $files;
    }

    /**
     * @param array<string, string> $files
     * @param iterable<string, string> $modules
     */
    private static function add(array &$files, iterable $modules): void
    {
        $taken = array_change_key_case($files);
        foreach ($modules as $path => $source) {
            // Paths that only differ in case are one file on macOS and Windows.
            $key = strtolower($path);
            if (isset($taken[$key])) {
                throw new LogicException("Two classes or methods generate the same file, $path. Rename one of them.");
            }
            $taken[$key] = $files[$path] = $source;
        }
    }

    /** @return array<string, string> */
    private function runtime(string $defaultLocale): array
    {
        $files = [
            'translator.ts' => $this->layout->translations
                ? (string) file_get_contents(__DIR__ . '/../../templates/translator.ts.tpl')
                : "export const createTrans = (_locale: string) => undefined\n",
            'context.ts' => strtr((string) file_get_contents(__DIR__ . '/../../templates/context.ts.tpl'), [
                '"__LIAISON_DEFAULT_LOCALE__"' => json_encode($defaultLocale, JSON_THROW_ON_ERROR),
                '/*__LIAISON_PAGE_GROUPS__*/' => $this->pageGlobs(),
            ]),
            'liaison.ts' => <<<'TS'
                export { defineLiaison } from './context'
                export { useRouter, useForm, useQuery, useMutation, usePoll } from '#liaison-runtime'

                TS,
        ];
        if ($this->layout->translations) {
            $files['liaison.ts'] .= "import { useContext } from './context'\nexport function useTranslator() { return { trans: useContext().trans } }\n";
        }
        return $files;
    }

    private function pageGlobs(): string
    {
        $groups = [];
        foreach ($this->layout->pages as $directory) {
            $root = Path::makeRelative('/', '/' . $this->layout->generated);
            // The folder names matched by * become the page prefix.
            $pattern = str_replace(['\*', '/'], ['([^/]+)', '\/'], preg_quote("./$directory/"));
            $groups[] = "[/^$pattern/, import.meta.glob<DefineComponent>('./$directory/**/*.vue', {base: '$root', import: 'default'})]";
        }
        return implode(",\n", $groups);
    }
}
