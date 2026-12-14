<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\ProjectLayout;
use Kuleuven\Liaison\Runtime\MappedInput;
use Kuleuven\Liaison\Runtime\RouteKind;
use LogicException;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Route;

/** @internal Emit data-only endpoint modules from discovered route families. */
final class EndpointEmitter
{
    /** @var list<string> */
    public array $diagnostics = [];

    public function __construct(
        private readonly ProjectLayout $layout,
        private readonly string $projectDir,
    ) {}

    /**
     * @param array<string, array{class: string, controller: ReflectionMethod, variants: array<string, Route>}> $families
     * @return array<string, string>
     */
    public function emit(array $families, TypeScript $types): array
    {
        $groups = [];
        foreach ($families as $name => $family) {
            $groups[$family['class']][$family['controller']->name][$name] = $family;
        }
        $files = [];
        $locations = [];
        foreach ($groups as $class => $methods) {
            $base = str_replace('\\', '/', $class);
            $exports = [];
            foreach ($methods as $method => $routes) {
                $location = $this->location(array_first($routes)['controller']);
                TypeModule::checkExport($method, "$class::$method ($location)");
                $path = "$base/$method.ts";
                $module = new TypeModule($path, 'Endpoint');
                $parts = [];
                $entries = [];
                foreach ($routes as $name => $family) {
                    $symbol = count($routes) === 1 ? 'endpoint' : 'endpoint' . count($entries);
                    $parts[] = $this->endpoint($name, $family, $types, $module, $symbol);
                    $entries[] = json_encode($name, JSON_THROW_ON_ERROR) . ": $symbol";
                }
                $parts[] = count($routes) === 1
                    ? 'export default endpoint'
                    : 'export default { ' . implode(', ', $entries) . ' } as const';
                $this->put(
                    $files,
                    $locations,
                    $path,
                    "import type { Endpoint } from '@kuleuven/liaison-vue'\n" . $module->imports()
                        . implode("\n", $parts),
                    "$class::$method ($location)",
                );
                $export = $method === '__invoke' ? 'default' : $method;
                $exports[] = "export { default as $export } from './" . basename($base) . "/$method'";
            }
            $this->put($files, $locations, "$base.ts", implode("\n", $exports), $class);
        }
        ksort($files);
        return $files;
    }

    /** @param array<string, string> $files @param array<string, string> $locations */
    private function put(array &$files, array &$locations, string $path, string $source, string $location): void
    {
        $key = strtolower($path);
        if (isset($locations[$key])) {
            throw new LogicException("Conflicting module $path: {$locations[$key]} and $location.");
        }
        $locations[$key] = $location;
        $files[$path] = $source . "\n";
    }

    /**
     * @param array{class: string, controller: ReflectionMethod, variants: array<string, Route>} $family
     */
    private function endpoint(
        string $name,
        array $family,
        TypeScript $types,
        TypeModule $module,
        string $symbol,
    ): string {
        $route = array_first($family['variants']) ?? throw new LogicException("Missing variants for $name.");
        $controller = $family['controller'];
        $verbs = Discovery::verbs($route);
        $verb = count($verbs) === 1 ? strtolower($verbs[0]) : null;
        $format = $route->getDefault('_format');
        $kind = $verb === null ? null : RouteKind::classify($verb, is_string($format) ? $format : null, $controller);
        $diagnostic = null;
        $queryCount = $bodyCount = 0;
        foreach ($controller->getParameters() as $parameter) {
            $queryCount += count($parameter->getAttributes(MapQueryString::class));
            $bodyCount += count($parameter->getAttributes(MapRequestPayload::class));
        }
        if (
            $queryCount > 1
            || $bodyCount > 1
            || $queryCount && $bodyCount
            || $verb === 'get' && $bodyCount
            || $verb !== 'get' && $queryCount
        ) {
            $kind = null;
            $diagnostic = 'Ambiguous mapped inputs; use one mapped query for GET or one mapped body for writes. URL still available.';
        }
        if (!in_array($verb, ['get', 'post', 'put', 'patch', 'delete'], true)) {
            $kind = null;
            $diagnostic = 'Declare one supported HTTP verb for a typed transport. URL still available.';
        }
        $capability = match ($kind) {
            RouteKind::Page => 'page',
            RouteKind::Action => 'form',
            RouteKind::Json => $verb === 'get' ? 'query' : 'mutation',
            default => 'url',
        };
        if ($kind === null && $diagnostic === null) {
            $diagnostic = $verb === 'get'
                ? 'Declare Response for a page or a concrete DTO with JSON format for useQuery. URL still available.'
                : strtoupper($verb ?? '')
                . ' returns an opaque response; declare RedirectResponse for useForm or a concrete JSON DTO for useMutation. URL still available.';
        }
        $query = $body = 'undefined';
        if ($kind !== null && $verb !== null && ($mapping = MappedInput::forController($controller, $verb))) {
            $type = $mapping->parameter->getType();
            if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
                throw new LogicException("$name: give {$mapping->parameter->name} a concrete input DTO.");
            }
            $alias = $types->named($type->getName(), $module, true);
            $input = $mapping->key === null ? $alias : '{ ' . TypeScript::field($mapping->key, $alias) . ' }';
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
        if ($kind === RouteKind::Json) {
            $result = $types->reflected($controller, $module);
        }
        $parameters = [];
        $parameterTypes = [];
        foreach ($controller->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && $type->getName() === 'int') {
                $parameterTypes[$parameter->name] = 'number';
            }
        }
        $variables = Discovery::variables($route);
        foreach ($variables as $variable => $optional) {
            $parameters[] = TypeScript::field($variable, $parameterTypes[$variable] ?? 'string', $optional);
        }
        $params = $parameters ? '{ ' . implode('; ', $parameters) . ' }' : 'undefined';
        $definitions = [];
        $localized = false;
        foreach ($family['variants'] as $key => $variant) {
            $definitions[$key] = new RouteDefinitions()->normalize($variant);
            $localized =
                $localized
                || $variant->hasDefault('_locale')
                || in_array('_locale', $variant->compile()->getVariables(), true);
        }
        $doc = "{$family['class']}::{$controller->name} ($name), " . $this->location($controller);
        if (!$this->layout->isPublic($family['class'])) {
            $this->diagnostics[] = $doc . ': no public import. Configure liaison.namespaces and rerun liaison:install.';
        }
        if ($diagnostic !== null) {
            $this->diagnostics[] = $doc . ': ' . $diagnostic;
        }
        $data = json_encode(
            [
                'name' => $name,
                'method' => $verb,
                'capability' => $capability,
                'variables' => array_keys($variables),
                'localized' => $localized,
                'routes' => $definitions,
                ...($diagnostic ? ['diagnostic' => $diagnostic] : []),
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
        $methodType = $verb === null ? 'null' : "'" . addslashes($verb) . "'";
        $localeType = $localized ? 'true' : 'false';
        return (
            '/** '
            . str_replace('*/', '* /', $doc . ($diagnostic ? "\n * $diagnostic" : ''))
            . " */\nconst $symbol: Endpoint<$params, $query, $body, $result, '$capability', $methodType, $localeType> = $data\n"
        );
    }

    private function location(ReflectionMethod $method): string
    {
        $file = $method->getFileName();
        return $file ? Path::makeRelative($file, $this->projectDir) . ':' . $method->getStartLine() : 'unknown';
    }
}
