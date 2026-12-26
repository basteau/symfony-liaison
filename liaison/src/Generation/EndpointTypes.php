<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use BackedEnum;
use Basteau\Liaison\Runtime\MappingAttribute;
use ReflectionParameter;

/** @internal Emit wire types, recording references on the consuming module. */
final class EndpointTypes
{
    /**
     * @param list<string> $components
     * @return list<string> Members of the endpoint contract. A missing member has no declaration.
     */
    public static function render(
        RouteFamily $family,
        Transport $transport,
        TypeScript $types,
        TypeModule $module,
        array $components,
    ): array {
        $controller = $family->controller;
        $verb = $transport->verb;
        $query = $body = 'undefined';
        $mapping = $transport->input;
        if ($mapping?->query) {
            $query = self::query($mapping->query, $types, $module);
        }
        if ($mapping?->dto !== null) {
            $types->checkInputRoots($mapping->dto, array_keys($mapping->query + $mapping->files), $family->name);
            $alias = $types->dto($mapping->dto, $module, true) . ($mapping->list ? '[]' : '');
            $input = $mapping->key === null ? $alias : '{ ' . TypeModule::field($mapping->key, $alias) . ' }';
            if ($mapping->optional) {
                $input .= ' | undefined';
            }
            if ($verb === 'get') {
                $query = $input;
            } else {
                $body = $input;
            }
        }
        if ($mapping?->files) {
            $files = self::files($mapping->files, $types);
            $body = $body === 'undefined' ? $files : "$body & $files";
        }
        $result = match ($transport->kind) {
            'redirect', 'download' => 'never',
            'query', 'mutation' => $types->member($controller, $module),
            'page' => $components
                ? implode(' | ', array_map(static fn(string $page): string => $module->reference(
                    "pages/$page.d.ts",
                    'Props',
                ), $components))
                : 'unknown',
            default => 'unknown',
        };
        $params = self::parameters($family, $types, $module);

        $members = [];
        foreach (['params' => $params, 'query' => $query, 'body' => $body, 'result' => $result] as $name => $type) {
            $optional = str_ends_with($type, ' | undefined');
            if ($type !== 'undefined' && $type !== 'never') {
                $members[] = TypeModule::field($name, $optional ? substr($type, 0, -12) : $type, $optional);
            }
        }

        return $members;
    }

    /** @param non-empty-array<string, ReflectionParameter> $query */
    private static function query(array $query, TypeScript $types, TypeModule $module): string
    {
        $fields = [];
        $optional = true;
        foreach ($query as $name => $parameter) {
            $type = self::scalar($parameter, $types, $module);
            $omit = MappingAttribute::optional($parameter);
            $optional = $optional && $omit;
            $fields[] = TypeModule::field($name, $type, $omit, $types->locations->of($parameter));
        }

        return '{ ' . implode('; ', $fields) . ' }' . ($optional ? ' | undefined' : '');
    }

    /** @param non-empty-array<string, ReflectionParameter> $files */
    private static function files(array $files, TypeScript $types): string
    {
        $fields = [];
        foreach ($files as $field => $parameter) {
            $many = MappingAttribute::multiple($parameter);
            // A form starts without a file, so null is always allowed.
            $fields[] = TypeModule::field(
                $field,
                $many ? 'File[]' : 'File | null',
                $parameter->allowsNull() || $parameter->isOptional(),
                $types->locations->of($parameter),
            );
        }

        return '{ ' . implode('; ', $fields) . ' }';
    }

    private static function scalar(ReflectionParameter $parameter, TypeScript $types, TypeModule $module): string
    {
        $native = ltrim((string) $parameter->getType(), '?');
        return match ($native) {
            'int', 'float' => 'number',
            'bool' => 'boolean',
            default => is_subclass_of($native, BackedEnum::class) ? $types->dto($native, $module) : 'string',
        };
    }

    private static function parameters(RouteFamily $family, TypeScript $types, TypeModule $module): string
    {
        $parameters = [];
        $arguments = array_column($family->controller->getParameters(), null, 'name');
        foreach (RouteFamily::variables($family->route) as $variable => $optional) {
            $type = isset($arguments[$variable]) ? self::scalar($arguments[$variable], $types, $module) : 'string';
            $parameters[] = TypeModule::field(
                $variable,
                $type === 'boolean' ? 'string' : $type,
                $optional,
                $types->locations->of($arguments[$variable] ?? $family->controller),
            );
        }

        return $parameters ? '{ ' . implode('; ', $parameters) . ' }' : 'undefined';
    }
}
