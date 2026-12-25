<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;
use ReflectionMethod;
use Symfony\Component\Filesystem\Path;

/** @internal Emit data-only endpoint modules from discovered route families. */
final class EndpointEmitter
{
    /** @param array<string, list<string>> $components */
    public function __construct(
        private readonly string $projectDir,
        private readonly array $components = [],
    ) {}

    /**
     * @param array<string, RouteFamily> $families
     * @return iterable<string, string> Source by module path.
     */
    public function emit(array $families, TypeScript $types): iterable
    {
        $groups = [];
        foreach ($families as $name => $family) {
            $groups[$family->class][$family->controller->name][$name] = $family;
        }
        foreach ($groups as $class => $methods) {
            $base = str_replace('\\', '/', $class);
            $imports = [];
            $actions = [];
            foreach ($methods as $method => $routes) {
                $location = $this->location($routes[array_key_first($routes)]->controller);
                // Re-export names can be JS keywords, as in Symfony's new() and delete() actions.
                if ($method === 'default' && array_key_exists('__invoke', $methods)) {
                    throw new LogicException(
                        "$class::default ($location) conflicts with the default export of __invoke().",
                    );
                }
                $path = "$base/$method.ts";
                yield $path => $this->methodSource($path, $routes, $types, $location);
                $export = $method === '__invoke' ? 'default' : $method;
                $symbol = 'e' . count($imports);
                $imports[] = "import $symbol from './" . basename($base) . "/$method'";
                $binding = "bindAction($symbol, context)";
                if (count($routes) > 1) {
                    $variants = [];
                    foreach (array_keys($routes) as $name) {
                        $key = json_encode($name, JSON_THROW_ON_ERROR);
                        $variants[] = "[$key]: bindAction({$symbol}[$key], context)";
                    }
                    $binding = '{ ' . implode(', ', $variants) . ' }';
                }
                $actions[] = "  $export: $binding";
            }
            $name = preg_replace('/Controller$/', '', basename($base)) ?: 'Controller';
            yield "$base.ts" =>
                "import { bindAction, readContext, type RoutingContext } from '#liaison-runtime'\n"
                    . implode("\n", $imports)
                    . "\nexport const bind$name = (context: () => RoutingContext) => ({\n"
                    . implode(",\n", $actions)
                    . "\n})\nexport function use$name() {\n  const context = readContext<RoutingContext>()\n  return bind$name(() => context)\n}\n";
        }
    }

    /** @param non-empty-array<string, RouteFamily> $routes */
    private function methodSource(string $path, array $routes, TypeScript $types, string $location): string
    {
        $module = new TypeModule($path, 'Endpoint');
        $single = count($routes) === 1;
        $parts = [];
        $entries = [];
        foreach ($routes as $name => $family) {
            $symbol = $single ? 'endpoint' : 'endpoint' . count($entries);
            $transport = Transport::forFamily($family);
            $doc = "{$family->class}::{$family->controller->name} ($name), $location";
            if (is_string($transport)) {
                $verbs = implode('|', RouteFamily::verbs($family->route)) ?: 'ANY';
                $types->problems[] = "$doc [$verbs {$family->route->getPath()}]: $transport";
                continue;
            }
            $action = $family->controller->getDeclaringClass()->name . '::' . $family->controller->name;
            $wire = EndpointTypes::render($family, $transport, $types, $module, $this->components[$action] ?? []);
            $parts[] = EndpointDefinition::render($family, $transport, $symbol, $doc, $wire);
            $entries[] = json_encode($name, JSON_THROW_ON_ERROR) . ": $symbol";
        }
        $parts[] = $single ? 'export default endpoint' : 'export default { ' . implode(', ', $entries) . ' } as const';

        return "import type { Endpoint } from '#liaison-runtime'\n" . $module->imports() . implode("\n", $parts) . "\n";
    }

    private function location(ReflectionMethod $method): string
    {
        $file = $method->getFileName();
        return $file ? Path::makeRelative($file, $this->projectDir) . ':' . $method->getStartLine() : 'unknown';
    }
}
