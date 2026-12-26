<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Routing\Route;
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
                || !filter_var($route->getOption('expose') ?? true, FILTER_VALIDATE_BOOL)
            ) {
                continue;
            }
            $name = $route->getDefault('_canonical_route') ?? $key;
            if (!is_string($name)) {
                throw new LogicException("Expected a canonical name for $key.");
            }
            [$class, $controller] = self::controller($route) ?? throw new LogicException(
                "Cannot find the controller method of route '$name'. Set its liaison_controller option to "
                . 'Class::method, or set expose: false to skip the generated import.',
            );
            $families[$name] ??= new RouteFamily($name, $class, $controller, $route);
            $families[$name]->add($key, $class, $controller, $route);
        }
        return $families;
    }

    /**
     * Inertia can only visit an enrolled route. Any other one reloads the document and loses the layout's state.
     *
     * @param array<string, list<string>> $components Component names by FQCN::method.
     * @return list<string>
     */
    public function unenrolled(RouteCollection $routes, array $components): array
    {
        $problems = [];
        foreach ($routes as $name => $route) {
            // An explicit false says that a full page load is intended.
            [$class, $method] = $route->hasDefault('_liaison') ? [null, null] : self::controller($route);
            $pages = $components["$class::$method?->name"] ?? $components["$method?->class::$method?->name"] ?? null;
            if ($pages !== null) {
                $problems[] =
                    "Route '$name' renders the page '$pages[0]' without the default _liaison: true. "
                    . 'Add it, or set it to false to reload the document on every visit.';
            }
        }

        return $problems;
    }

    /** @return array{class-string, ReflectionMethod}|null */
    private static function controller(Route $route): ?array
    {
        $target = $route->getOption('liaison_controller') ?? $route->getDefault('_controller');
        [$class, $method] = [...(is_string($target) ? explode('::', $target, 2) : (array) $target), '__invoke', null];

        return (
            is_string($class) && class_exists($class) && is_string($method) && method_exists($class, $method)
                // An inherited method belongs to the registered subclass.
                ? [(new ReflectionClass($class))->getName(), new ReflectionMethod($class, $method)]
                : null
        );
    }
}
