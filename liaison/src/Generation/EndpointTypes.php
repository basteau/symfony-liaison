<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use BackedEnum;
use LogicException;
use ReflectionNamedType;
use ReflectionParameter;

/** @internal Emit wire types, recording references on the consuming module. */
final class EndpointTypes
{
    /** @param list<string> $components */
    public static function render(
        RouteFamily $family,
        Transport $transport,
        TypeScript $types,
        TypeModule $module,
        array $components,
    ): string {
        $controller = $family->controller;
        $verb = $transport->verb;
        $name = $family->name;
        $query = $body = 'undefined';
        $mapping = $transport->input;
        if ($mapping?->query) {
            $query = self::query($mapping->query, $types, $module);
        } elseif ($mapping?->dto !== null) {
            $alias = $types->dto($mapping->dto, $module, true) . ($mapping->list ? '[]' : '');
            $input = $mapping->key === null ? $alias : '{ ' . TypeModule::field($mapping->key, $alias) . ' }';
            if ($mapping->optional && !$mapping->files) {
                $input .= ' | undefined';
            }
            if ($verb === 'get') {
                $query = $input;
            } else {
                $body = $input;
            }
        }
        if ($mapping?->files) {
            $files = self::files($mapping->files, $name);
            $body = $body === 'undefined' ? $files : "$body & $files";
        }
        $result = 'undefined';
        if (in_array($transport->capability, ['query', 'mutation'], true)) {
            $result = $types->member($controller, $module);
        } elseif ($transport->capability === 'page' && $components) {
            $result = implode(' | ', array_map(static fn(string $page): string => $module->reference(
                "pages/$page.ts",
                'Props',
            ), $components));
        }
        $params = self::parameters($family, $types, $module);

        return "$params, $query, $body, $result";
    }

    /** @param non-empty-array<string, ReflectionParameter> $query */
    private static function query(array $query, TypeScript $types, TypeModule $module): string
    {
        $fields = [];
        $optional = true;
        foreach ($query as $name => $parameter) {
            $native = ltrim((string) $parameter->getType(), '?');
            $type = match (true) {
                is_subclass_of($native, BackedEnum::class) => $types->dto($native, $module),
                $native === 'string' => 'string',
                $native === 'bool' => 'boolean',
                default => 'number',
            };
            $omit = $parameter->allowsNull() || $parameter->isDefaultValueAvailable();
            $optional = $optional && $omit;
            $fields[] = TypeModule::field($name, $type, $omit);
        }

        return '{ ' . implode('; ', $fields) . ' }' . ($optional ? ' | undefined' : '');
    }

    /** @param non-empty-array<string, ReflectionParameter> $files */
    private static function files(array $files, string $route): string
    {
        $fields = [];
        foreach ($files as $field => $parameter) {
            if ($field !== $parameter->name) {
                // Symfony reports violations under the argument name.
                throw new LogicException(
                    "$route: rename \${$parameter->name} to match the upload field '$field', so its errors reach the form.",
                );
            }
            $many = $parameter->isVariadic() || (string) $parameter->getType() === 'array';
            // A form starts without a file, so null is always allowed.
            $fields[] = TypeModule::field(
                $field,
                $many ? 'File[]' : 'File | null',
                $parameter->allowsNull() || $parameter->isOptional(),
            );
        }

        return '{ ' . implode('; ', $fields) . ' }';
    }

    private static function parameters(RouteFamily $family, TypeScript $types, TypeModule $module): string
    {
        $parameters = [];
        $parameterTypes = [];
        $variables = RouteFamily::variables($family->route);
        foreach ($family->controller->getParameters() as $parameter) {
            if (!isset($variables[$parameter->name])) {
                continue;
            }
            $type = $parameter->getType();
            $class = $type instanceof ReflectionNamedType ? $type->getName() : '';
            if ($class === 'int') {
                $parameterTypes[$parameter->name] = 'number';
            } elseif (is_subclass_of($class, BackedEnum::class)) {
                $parameterTypes[$parameter->name] = $types->dto($class, $module);
            }
        }
        foreach ($variables as $variable => $optional) {
            $parameters[] = TypeModule::field($variable, $parameterTypes[$variable] ?? 'string', $optional);
        }

        return $parameters ? '{ ' . implode('; ', $parameters) . ' }' : 'undefined';
    }
}
