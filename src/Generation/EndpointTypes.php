<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\Runtime\MappedInput;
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
        if (
            $transport->capability !== 'url' && $verb !== null && ($mapping = MappedInput::forController(
                $controller,
                $verb,
            ))
        ) {
            $type = $mapping->parameter->getType();
            if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
                throw new LogicException("$name: give {$mapping->parameter->name} a concrete input DTO.");
            }
            $alias = $types->named($type->getName(), $module, true);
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
            $result = $types->reflected($controller, $module);
        }
        $parameters = [];
        $parameterTypes = [];
        foreach ($controller->getParameters() as $parameter) {
            $type = $parameter->getType();
            if (in_array((string) $type, ['int', '?int'], true)) {
                $parameterTypes[$parameter->name] = 'number';
            }
        }
        $variables = RouteFamily::variables($family->route);
        foreach ($variables as $variable => $optional) {
            $parameters[] = TypeModule::field($variable, $parameterTypes[$variable] ?? 'string', $optional);
        }
        $params = $parameters ? '{ ' . implode('; ', $parameters) . ' }' : 'undefined';
        return "$params, $query, $body, $result";
    }
}
