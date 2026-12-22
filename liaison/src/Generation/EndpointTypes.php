<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use BackedEnum;
use LogicException;
use ReflectionNamedType;

/** @internal Emit wire types, recording references on the consuming module. */
final class EndpointTypes
{
    public static function render(
        RouteFamily $family,
        Transport $transport,
        TypeScript $types,
        TypeModule $module,
    ): string {
        $controller = $family->controller;
        $verb = $transport->verb;
        $name = $family->name;
        $query = $body = 'undefined';
        $mapping = $transport->input;
        if ($mapping !== null) {
            $type = $mapping->parameter->getType();
            $class = $type instanceof ReflectionNamedType ? $type->getName() : '';
            if (!class_exists($class)) {
                throw new LogicException("$name: give {$mapping->parameter->name} a concrete input DTO.");
            }
            $alias = $types->dto($class, $module, true);
            $input = $mapping->key === null ? $alias : '{ ' . TypeModule::field($mapping->key, $alias) . ' }';
            if ($verb === 'get') {
                $query =
                    $input
                    . (
                        $mapping->parameter->allowsNull() || $mapping->parameter->isDefaultValueAvailable()
                            ? ' | undefined'
                            : ''
                    );
            } else {
                $body = $input;
            }
        }
        $result = 'undefined';
        if (in_array($transport->capability, ['query', 'mutation'], true)) {
            $result = $types->member($controller, $module);
        }
        $params = self::parameters($family, $types, $module);

        return "$params, $query, $body, $result";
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
