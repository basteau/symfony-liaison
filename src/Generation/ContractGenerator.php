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
        $paths = $forms = $requests = [];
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
            if ($kind === RouteKind::Page) {
                $params[] = '_locale?: string';
                $params[] = '_fragment?: string';
                if ($mapping && $input !== null) {
                    $optional = $mapping->parameter->allowsNull() || $mapping->parameter->isDefaultValueAvailable();
                    $params[] = TypeScript::field('_query', $input, $optional);
                    $required = $required || !$optional;
                }
                $optional = $required ? '' : '?';
                $paths[$name] = "(name: $routeName, params$optional: { " . implode('; ', $params) . ' }): string';
                continue;
            }

            $initial = $input ? "initial: $input" : 'initial: Record<string, never> = {}';
            $input ??= 'Record<string, never>';
            $paramType = '{ ' . implode('; ', $params) . ' }';
            $url = $params ? "(params: $paramType) => path($routeName, params)" : "path($routeName)";
            $function = 'use' . TypeScript::identifier($name);
            if ($kind === RouteKind::Action) {
                $function .= 'Form';
                $call = "useAction(initial, '$verb', $url)";
            } else {
                $output = $types->reflected($controller);
                $generic = $params ? ", $paramType" : '';
                $call = "bindRequest<$input, Contracts.$output$generic>(initial, '$verb', $url)";
            }

            if (isset($exported[$function]) && $exported[$function] !== $name) {
                throw new LogicException("$name and {$exported[$function]} both export $function. Rename a route.");
            }
            $exported[$function] = $name;
            $binding = <<<TS
                export function $function($initial) {
                  const { path } = readContext<AppContext>()
                  return $call
                }
                TS;
            if ($kind === RouteKind::Action) {
                $forms[$name] = $binding;
            } else {
                $requests[$name] = $binding;
            }
        }

        $renders->export();

        return [
            'contracts.ts' => $types->render(),
            'liaison.ts' => $this->liaison($paths, $forms),
            'api.ts' => $this->api($requests),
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

    /**
     * @param array<string, string> $paths
     * @param array<string, string> $forms
     */
    private function liaison(array $paths, array $forms): string
    {
        ksort($paths);
        ksort($forms);
        $body = $forms ? "\n" . implode("\n\n", $forms) . "\n" : '';
        $imports = $forms ? 'useAction, ' : '';
        $signatures = implode("\n  ", $paths);
        $types = str_contains($body . $signatures, 'Contracts.') ? "import type * as Contracts from './contracts'\n" : '';

        return <<<TS
            import { {$imports}useLiaison as readContext } from '@kuleuven/liaison-vue'
            import type { createContext } from '../context'
            $types
            export type AppContext = Awaited<ReturnType<typeof createContext>>

            type PagePath = {
              $signatures
            }

            export function useLiaison() {
              const { path, trans } = readContext<AppContext>()
              return { path: path as PagePath, trans }
            }
            $body
            TS;
    }

    /** @param array<string, string> $requests */
    private function api(array $requests): string
    {
        if (!$requests) {
            return "export {}\n";
        }

        ksort($requests);
        $body = implode("\n\n", $requests);

        return <<<TS
            import { useRequest as bindRequest, useLiaison as readContext } from '@kuleuven/liaison-vue'
            import type * as Contracts from './contracts'
            import type { AppContext } from './liaison'

            $body

            TS;
    }
}
