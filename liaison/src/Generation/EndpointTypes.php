<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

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
        $parameter = $mapping?->parameter;
        if ($parameter !== null) {
            $type = $parameter->getType();
            $class = $type instanceof ReflectionNamedType ? $type->getName() : '';
            if (!class_exists($class)) {
                throw new LogicException("$name: give {$parameter->name} a concrete input DTO.");
            }
            $alias = $types->dto($class, $module, true);
            $input = $mapping->key === null ? $alias : '{ ' . TypeModule::field($mapping->key, $alias) . ' }';
            if ($verb === 'get') {
                $query =
                    $input . ($parameter->allowsNull() || $parameter->isDefaultValueAvailable() ? ' | undefined' : '');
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
        foreach ($family->controller->getParameters() as $parameter) {
            $type = $parameter->getType();
            $class = $type instanceof ReflectionNamedType ? $type->getName() : '';
            if ($class === 'int') {
                $parameterTypes[$parameter->name] = 'number';
            } elseif (is_subclass_of($class, BackedEnum::class)) {
                $parameterTypes[$parameter->name] = $types->dto($class, $module);
            }
        }
        $variables = RouteFamily::variables($family->route);
        foreach ($variables as $variable => $optional) {
            $parameters[] = TypeModule::field($variable, $parameterTypes[$variable] ?? 'string', $optional);
        }

        return $parameters ? '{ ' . implode('; ', $parameters) . ' }' : 'undefined';
    }
}
