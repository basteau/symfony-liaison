<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;
use ReflectionMethod;
use Symfony\Component\Routing\Route;

/** @internal One canonical name and its compatible localized variants. */
final class RouteFamily
{
    /** @var array<string, Route> */
    public array $variants = [];

    /** @param class-string $class */
    public function __construct(
        public readonly string $name,
        public readonly string $class,
        public readonly ReflectionMethod $controller,
        public readonly Route $route,
    ) {}

    public function add(string $key, string $class, ReflectionMethod $controller, Route $route): void
    {
        if (
            $class !== $this->class
            || $controller->name !== $this->controller->name
            || self::verbs($route) !== self::verbs($this->route)
            || self::variables($route) !== self::variables($this->route)
            || $route->getDefault('_format') !== $this->route->getDefault('_format')
        ) {
            $first = array_key_first($this->variants);
            throw new LogicException(
                "Incompatible localized signature for $this->name: $first ($this->class::{$this->controller->name}) and $key ($class::{$controller->name}).",
            );
        }
        $this->variants[$key] = $route;
    }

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
    public static function variables(Route $route): array
    {
        $variables = [];
        foreach ($route->compile()->getVariables() as $variable) {
            if (is_string($variable) && $variable !== '_locale') {
                $variables[$variable] = $route->hasDefault($variable);
            }
        }
        ksort($variables);
        return $variables;
    }
}
