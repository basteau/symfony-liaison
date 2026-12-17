<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

/** @internal Render a single endpoint without retaining sibling methods. */
final class EndpointDefinition
{
    public static function render(
        RouteFamily $family,
        Transport $transport,
        string $symbol,
        string $doc,
        string $wire,
    ): string {
        $name = $family->name;
        $verb = $transport->verb;
        $diagnostic = $transport->diagnostic;
        $capability = $transport->capability;
        $variables = RouteFamily::variables($family->route);
        $definitions = [];
        $localized = false;
        foreach ($family->variants as $key => $variant) {
            $definitions[$key] = (new RouteDefinitions())->normalize($variant);
            $localized =
                $localized
                || $variant->hasDefault('_locale')
                || in_array('_locale', $variant->compile()->getVariables(), true);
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
        $capabilityType = json_encode($capability, JSON_THROW_ON_ERROR);
        $methodType = json_encode($verb, JSON_THROW_ON_ERROR);
        $localeType = $localized ? 'true' : 'false';
        return (
            '/** '
            . str_replace('*/', '* /', $doc . ($diagnostic ? "\n * $diagnostic" : ''))
            . " */\nconst $symbol: Endpoint<$wire, $capabilityType, $methodType, $localeType> = $data\n"
        );
    }
}
