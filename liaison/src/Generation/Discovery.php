<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use ReflectionMethod;
use Symfony\Component\Routing\RouteCollection;

/** @internal Discover the final collection without invoking application code. */
final class Discovery
{
    /** @return array<string, RouteFamily> */
    public function discover(RouteCollection $routes): array
    {
        $families = [];
        $ordered = $routes->all();
        ksort($ordered);
        foreach ($ordered as $key => $route) {
            if (
                !filter_var($route->getDefault('_liaison'), FILTER_VALIDATE_BOOL)
                || !filter_var($route->getOption('expose'), FILTER_VALIDATE_BOOL)
            ) {
                continue;
            }
            $name = $route->getDefault('_canonical_route') ?? $key;
            $target = $route->getOption('liaison_controller') ?? $route->getDefault('_controller');
            $target = is_string($target) ? explode('::', $target, 2) : $target;
            if (!is_string($name)) {
                throw new LogicException("Expected a canonical name for $key.");
            }
            $method = is_array($target) ? $target[1] ?? '__invoke' : null;
            if (
                !is_array($target)
                || !isset($target[0])
                || !is_string($target[0])
                || !class_exists($target[0])
                || !is_string($method)
            ) {
                throw new LogicException("Set the controller or liaison_controller option to Class::method for $name.");
            }
            $class = (new \ReflectionClass($target[0]))->getName();
            $controller = new ReflectionMethod($class, $method);
            $families[$name] ??= new RouteFamily($name, $class, $controller, $route);
            $families[$name]->add($key, $class, $controller, $route);
        }
        return $families;
    }
}
