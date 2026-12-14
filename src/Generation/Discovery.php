<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use ReflectionMethod;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/** @internal Discover the final collection without invoking application code. */
final class Discovery
{
    /** @return array<string, array{class: string, controller: ReflectionMethod, variants: array<string, Route>}> */
    public function discover(RouteCollection $routes): array
    {
        $families = [];
        $ordered = $routes->all();
        ksort($ordered);
        foreach ($ordered as $key => $route) {
            if (!$route->getDefault('_liaison') || !$route->getOption('expose')) {
                continue;
            }
            $name = $route->getDefault('_canonical_route') ?? $key;
            $target = $route->getDefault('_controller');
            $target = is_string($target) ? explode('::', $target, 2) : $target;
            if (!is_array($target) || !isset($target[0]) || !is_string($target[0])) {
                throw new LogicException("Use a registered controller class or Class::method for $name.");
            }
            $class = $target[0];
            $controller = new ReflectionMethod($class, $target[1] ?? '__invoke');
            if (isset($families[$name])) {
                $previous = $families[$name];
                $first = array_first($previous['variants']);
                $variables = static fn(Route $r): array => array_values(array_diff($r->compile()->getVariables(), [
                    '_locale',
                ]));
                if (
                    $previous['class'] !== $class
                    || $previous['controller']->name !== $controller->name
                    || $first->getMethods() !== $route->getMethods()
                    || $variables($first) !== $variables($route)
                    || $first->getDefault('_format') !== $route->getDefault('_format')
                    || array_map($first->hasDefault(...), $variables($first)) !== array_map(
                        $route->hasDefault(...),
                        $variables($route),
                    )
                ) {
                    throw new LogicException(
                        "Incompatible localized signature for $name: {$previous['class']}::{$previous['controller']->name} and $class::{$controller->name}.",
                    );
                }
            } else {
                $families[$name] = ['class' => $class, 'controller' => $controller, 'variants' => []];
            }
            $families[$name]['variants'][$key] = $route;
        }
        return $families;
    }
}
