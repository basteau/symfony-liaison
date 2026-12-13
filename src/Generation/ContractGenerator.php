<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\Runtime\MappedInput;
use Kuleuven\Liaison\Runtime\RouteKind;
use LogicException;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/** @internal */
final class ContractGenerator
{
    /** @return array<string, string> */
    public function generate(RouteCollection $routes): array
    {
        $source = new Source();
        $types = new TypeScript($source);
        $renders = new RenderCalls($source, $types);
        $paths = $bindings = [];
        $exported = [];
        $ordered = $routes->all();
        ksort($ordered);
        foreach ($ordered as $key => $route) {
            if (!$route->getDefault('_liaison')) {
                continue;
            }

            $name = $route->getDefault('_canonical_route') ?? $key;
            $controller = $this->controller($route, $name);
            $verbs = array_diff($route->getMethods(), ['HEAD']);
            if (count($verbs) !== 1) {
                throw new LogicException("Declare a single HTTP method for $name.");
            }
            $verb = strtolower(array_first($verbs));
            if (!in_array($verb, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                throw new LogicException("Unsupported HTTP method '$verb' for $name.");
            }

            $kind = RouteKind::classify($verb, $route->getDefault('_format'), $controller);
            if ($kind === RouteKind::Page) {
                $renders->collect($controller);
            }
            if ($kind === null || !$route->getOption('expose')) {
                continue;
            }

            $mapping = MappedInput::forController($controller, $verb);
            $input = $mapping ? $this->input($mapping, $types) : null;
            [$params, $required] = $this->parameters($route, $controller);
            $routeName = json_encode($name, JSON_THROW_ON_ERROR);
            $endpoint = strtoupper($verb) . ' ' . $route->getPath() . " ($name) — {$controller->class}::{$controller->name}";
            $doc = '/** ' . str_replace('*/', '* /', $endpoint) . ' */';
            if ($kind === RouteKind::Page) {
                $params[] = '_locale?: string';
                $params[] = '_fragment?: string';
                if ($mapping && $input !== null) {
                    $optional = $mapping->parameter->allowsNull() || $mapping->parameter->isDefaultValueAvailable();
                    $params[] = TypeScript::field('_query', $input, $optional);
                    $required = $required || !$optional;
                }
                $optional = $required ? '' : '?';
                $paths[$name] = "$doc\n  (name: $routeName, params$optional: { " . implode('; ', $params) . ' }): string';
                continue;
            }

            $initial = $input ? "initial: $input" : 'initial: Record<string, never> = {}';
            $input ??= 'Record<string, never>';
            $paramType = '{ ' . implode('; ', $params) . ' }';
            $url = $params ? "(params: $paramType) => path($routeName, params)" : "path($routeName)";
            $function = 'use' . TypeScript::identifier($name);
            if ($kind === RouteKind::Action) {
                $function .= 'Form';
                $call = "Liaison.useAction(initial, '$verb', $url)";
            } else {
                $output = $types->reflected($controller);
                $generic = $params ? ", $paramType" : '';
                $call = "Liaison.useRequest<$input, Contracts.$output$generic>(initial, '$verb', $url)";
            }

            if (in_array($function, ['usePage', 'useLiaison'], true)) {
                throw new LogicException("Route '$name' would shadow $function. Rename the route.");
            }
            if (isset($exported[$function]) && $exported[$function] !== $name) {
                throw new LogicException("$name and {$exported[$function]} both export $function. Rename a route.");
            }
            $exported[$function] = $name;
            $bindings[$name] = <<<TS
                $doc
                export function $function($initial) {
                  const { path } = readContext()
                  return $call
                }
                TS;
        }

        $renders->export();

        return [
            'context.ts' => (string) file_get_contents(__DIR__ . '/../../templates/context.ts'),
            'contracts.ts' => $types->render(),
            'liaison.ts' => $this->liaison($paths),
            'api.ts' => $this->api($bindings),
        ];
    }

    private function controller(Route $route, string $name): ReflectionMethod
    {
        $controller = $route->getDefault('_controller');
        if (is_string($controller)) {
            $controller = explode('::', $controller, 2);
        }
        if (!is_array($controller) || !isset($controller[0])) {
            throw new LogicException("Use a controller class or Class::method for $name.");
        }

        return new ReflectionMethod($controller[0], $controller[1] ?? '__invoke');
    }

    private function input(MappedInput $mapping, TypeScript $types): string
    {
        $type = $mapping->parameter->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            throw new LogicException("Give {$mapping->parameter->name} a concrete input DTO.");
        }

        // Even when Symfony accepts an absent DTO, Inertia needs an object to edit.
        $dto = 'Contracts.' . $types->named($type->getName(), true);

        return $mapping->key === null ? $dto : '{ ' . TypeScript::field($mapping->key, $dto) . ' }';
    }

    /** @return array{list<string>, bool} */
    private function parameters(Route $route, ReflectionMethod $method): array
    {
        $types = [];
        foreach ($method->getParameters() as $param) {
            $type = $param->getType();
            if ($type instanceof ReflectionNamedType && $type->getName() === 'int') {
                $types[$param->name] = 'number';
            }
        }

        $fields = [];
        $required = false;
        foreach ($route->compile()->getVariables() as $key) {
            if ($key !== '_locale') {
                $optional = $route->hasDefault($key);
                $required = $required || !$optional;
                $fields[] = TypeScript::field($key, $types[$key] ?? 'string', $optional);
            }
        }

        return [$fields, $required];
    }

    /** @param array<string, string> $paths */
    private function liaison(array $paths): string
    {
        ksort($paths);
        $signatures = implode("\n  ", $paths);
        $types = str_contains($signatures, 'Contracts.') ? "import type * as Contracts from './contracts'\n" : '';

        return <<<TS
            import { useContext } from './context'
            $types
            export { Deferred, Head, Link, router, usePage } from '@kuleuven/liaison-vue'
            export { defineLiaison } from './context'
            export type * from './contracts'
            export * from './api'

            type PagePath = {
              $signatures
            }

            export function useLiaison() {
              const { path, trans } = useContext()
              return { path: path as PagePath, trans }
            }

            TS;
    }

    /** @param array<string, string> $bindings */
    private function api(array $bindings): string
    {
        if (!$bindings) {
            return "export {}\n";
        }

        ksort($bindings);
        $body = implode("\n\n", $bindings);
        $types = str_contains($body, 'Contracts.') ? "import type * as Contracts from './contracts'\n" : '';

        return <<<TS
            import * as Liaison from '@kuleuven/liaison-vue'
            import { useContext as readContext } from './context'
            $types
            $body

            TS;
    }
}
