<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;
use ReflectionMethod;
use Symfony\Component\Filesystem\Path;

/** @internal Emit data-only endpoint modules from discovered route families. */
final class EndpointEmitter
{
    /**
     * @param array<string, list<string>> $components
     * @param list<string> $enabledLocales
     */
    public function __construct(
        private readonly string $projectDir,
        private readonly array $components = [],
        private readonly array $enabledLocales = [],
        private readonly ?FormFields $fields = null,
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
            $exports = [];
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
                $export = $method === '__invoke' ? 'default' : "default as $method";
                $exports[] = "export { $export } from './" . basename($base) . "/$method'";
            }
            yield "$base.ts" => implode("\n", $exports) . "\n";
        }
    }

    /** @param non-empty-array<string, RouteFamily> $routes */
    private function methodSource(string $path, array $routes, TypeScript $types, string $location): string
    {
        $module = new TypeModule($path, 'endpoint');
        $single = count($routes) === 1;
        $parts = [];
        $entries = [];
        foreach ($routes as $name => $family) {
            $symbol = $single ? 'action' : 'action' . count($entries);
            $transport = Transport::forFamily($family);
            $doc = "{$family->class}::{$family->controller->name} ($name), $location";
            if (is_string($transport)) {
                $verbs = implode('|', RouteFamily::verbs($family->route)) ?: 'ANY';
                $types->problems[] = "$doc [$verbs {$family->route->getPath()}]: $transport";
                continue;
            }
            $action = $family->controller->getDeclaringClass()->name . '::' . $family->controller->name;
            $wire = EndpointTypes::render($family, $transport, $types, $module, $this->components[$action] ?? []);
            $parts[] = '/** ' . str_replace('*/', '* /', $doc) . ' */';
            // An unsupported input can be recursive. Generation reports that problem instead of its fields.
            $input = $transport->verb === 'get' || $types->problems ? null : $transport->input;
            $fields = $input === null ? null : $this->fields?->source($input);
            $source = EndpointDefinition::render($family, $transport, $wire, $this->enabledLocales, $fields);
            $parts[] = "const $symbol = $source\n";
            $entries[] = json_encode($name, JSON_THROW_ON_ERROR) . ": $symbol";
        }
        $parts[] = $single ? 'export default action' : 'export default { ' . implode(', ', $entries) . ' } as const';

        $runtime = str_repeat('../', substr_count($path, '/')) . 'runtime/endpoint';

        return "import { endpoint } from '$runtime'\n" . $module->imports() . implode("\n", $parts) . "\n";
    }

    private function location(ReflectionMethod $method): string
    {
        $file = $method->getFileName();
        return $file ? Path::makeRelative($file, $this->projectDir) . ':' . $method->getStartLine() : 'unknown';
    }
}
