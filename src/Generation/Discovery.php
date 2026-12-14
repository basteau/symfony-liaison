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
    /** @return list<string> */
    public static function verbs(Route $route): array
    {
        $verbs = $route->getMethods();
        if (in_array('GET', $verbs, true)) {
            $verbs = array_diff($verbs, ['HEAD']);
        }
        sort($verbs);
        return $verbs;
    }

    /** @return array<string, bool> */
    private function signature(Route $route): array
    {
        $variables = [];
        foreach ($route->compile()->getVariables() as $variable) {
            if ($variable !== '_locale')
                $variables[$variable] = $route->hasDefault($variable);
        }
        ksort($variables);
        return $variables;
    }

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
                $first = array_first($previous['variants']) ?? throw new LogicException("Missing variants for $name.");
                if (
                    $previous['class'] !== $class
                    || $previous['controller']->name !== $controller->name
                    || self::verbs($first) !== self::verbs($route)
                    || $this->signature($first) !== $this->signature($route)
                    || $first->getDefault('_format') !== $route->getDefault('_format')
                ) {
                    throw new LogicException(
                        "Incompatible localized signature for $name: "
                        . array_key_first($previous['variants'])
                        . " ({$previous['class']}::{$previous['controller']->name}) and $key ($class::{$controller->name}).",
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
