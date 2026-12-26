<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;
use ReflectionClass;

/** @internal Emit data-only endpoint modules and their types from discovered route families. */
final class EndpointEmitter
{
    /**
     * @param array<string, list<string>> $components
     * @param list<string> $enabledLocales
     */
    public function __construct(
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
        /** @var array<class-string, array<string, non-empty-array<string, RouteFamily>>> $groups */
        $groups = [];
        foreach ($families as $name => $family) {
            $groups[$family->class][$family->controller->name][$name] = $family;
        }
        foreach ($groups as $class => $methods) {
            $base = str_replace('\\', '/', $class);
            $exports = '';
            foreach ($methods as $method => $routes) {
                // Re-export names can be JS keywords, as in Symfony's new() and delete() actions.
                if ($method === 'default' && array_key_exists('__invoke', $methods)) {
                    $location = $types->locations->of($routes[array_key_first($routes)]->controller);
                    throw new LogicException(
                        "$class::default ($location) conflicts with the default export of __invoke().",
                    );
                }
                yield from $this->action("$base/$method", $routes, $types);
                $export = $method === '__invoke' ? 'default' : "default as $method";
                $exports .= "export { $export } from './" . basename($base) . "/$method'\n";
            }
            yield "$base.js" => $exports;
            $location = $types->locations->of(new ReflectionClass($class));
            yield "$base.d.ts" => DeclarationMap::mark($location) . $exports;
        }
    }

    /**
     * @param non-empty-array<string, RouteFamily> $routes
     * @return iterable<string, string>
     */
    private function action(string $path, array $routes, TypeScript $types): iterable
    {
        $module = new TypeModule("$path.d.ts", 'Contract');
        $code = $declarations = '';
        $entries = $members = [];
        foreach ($routes as $name => $family) {
            $suffix = count($routes) === 1 ? '' : (string) count($entries);
            $transport = Transport::forFamily($family);
            $location = $types->locations->of($family->controller);
            $doc = "{$family->class}::{$family->controller->name} ($name), $location";
            if (is_string($transport)) {
                $verbs = implode('|', RouteFamily::verbs($family->route)) ?: 'ANY';
                $types->problems[] = "$doc [$verbs {$family->route->getPath()}]: $transport";
                continue;
            }
            $action = $family->controller->getDeclaringClass()->name . '::' . $family->controller->name;
            $wire = EndpointTypes::render($family, $transport, $types, $module, $this->components[$action] ?? []);
            $contract = EndpointDefinition::contract($family, $transport, $wire, $this->enabledLocales);
            // An unsupported input can be recursive. Generation reports that problem instead of its fields.
            $input = $transport->verb === 'get' || $types->problems ? null : $transport->input;
            $fields = $input === null ? null : $this->fields?->source($input);
            $code .= "const action$suffix = " . EndpointDefinition::render($family, $transport, $fields) . "\n";
            $declarations .=
                "type Contract$suffix = $contract\n"
                . '/** '
                . str_replace('*/', '* /', $doc)
                . " */\n"
                . self::declaration($suffix, DeclarationMap::mark($location), $fields);
            $key = json_encode($name, JSON_THROW_ON_ERROR);
            $entries[] = "$key: action$suffix";
            $members[] = 'readonly ' . TypeModule::field($name, "typeof action$suffix", location: $location);
        }
        $runtime = str_repeat('../', substr_count($path, '/')) . 'runtime/endpoint';
        $single = count($routes) === 1;
        yield "$path.js" =>
            "import { endpoint } from '$runtime'\n"
                . $code
                . 'export default '
                . ($single ? 'action' : '{ ' . implode(', ', $entries) . ' }')
                . "\n";
        yield "$path.d.ts" =>
            "import type * as endpoint from '$runtime'\n"
                . $module->imports()
                . $declarations
                . ($single ? '' : 'declare const actions: { ' . implode('; ', $members) . " }\n")
                . 'export default '
                . ($single ? 'action' : 'actions')
                . "\n";
    }

    /** A signature of its own, because "go to definition" on a call also opens the signature. */
    private static function declaration(string $suffix, string $mark, ?string $fields): string
    {
        $arguments = "(...args: endpoint.Args<Contract$suffix>)";

        return (
            "declare const {$mark}action$suffix: {\n"
            . "  $mark$arguments: endpoint.Target<Contract$suffix>\n"
            . "  {$mark}absolute: $arguments => string\n"
            . "  readonly contract?: Contract$suffix\n"
            . ($fields === null ? '' : "  readonly {$mark}fields: " . FormFields::type($fields) . "\n")
            . "$mark}\n"
        );
    }
}
