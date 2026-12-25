<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Basteau\Liaison\Runtime\MappingAttribute;
use Symfony\UX\Router\RouteNormalizer;

/** @internal Render a single endpoint without retaining sibling methods. */
final class EndpointDefinition
{
    /** @param list<string> $enabledLocales */
    public static function render(
        RouteFamily $family,
        Transport $transport,
        string $symbol,
        string $wire,
        array $enabledLocales = [],
    ): string {
        $name = $family->name;
        $verb = $transport->verb;
        $variables = RouteFamily::variables($family->route);
        $definitions = [];
        $localized = false;
        foreach ($family->variants as $key => $variant) {
            $definitions[$key] = (new RouteNormalizer())->normalize($variant);
            $localized =
                $localized
                || $variant->hasDefault('_locale')
                || in_array('_locale', $variant->compile()->getVariables(), true);
        }
        $endpoint = [
            'name' => $name,
            'method' => $verb,
            'kind' => $transport->kind,
            'variables' => array_keys($variables),
            'localized' => $localized,
            'routes' => $definitions,
        ];
        $input = $transport->input;
        if ($input?->files) {
            if ($input->dto === null) {
                $endpoint['filesOnly'] = true;
            }
            $endpoint['uploads'] = array_map(MappingAttribute::multiple(...), $input->files);
        } elseif ($verb !== 'get' && $input?->dto === null) {
            $endpoint['bodyless'] = true;
        }
        $data = json_encode($endpoint, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $kindType = json_encode($transport->kind, JSON_THROW_ON_ERROR);
        $methodType = json_encode($verb, JSON_THROW_ON_ERROR);
        $localizedType = $localized ? 'true' : 'false';
        $nameType = json_encode($name, JSON_THROW_ON_ERROR);
        $signature = "$wire, $kindType, $methodType, $localizedType, $nameType";
        if ($localized) {
            $signature .= ', ' . self::localeType($family, $enabledLocales);
        }
        return "const $symbol: Endpoint<$signature> = $data\n";
    }

    /** @param list<string> $enabledLocales */
    private static function localeType(RouteFamily $family, array $enabledLocales): string
    {
        $locales = [];
        foreach ($family->variants as $key => $variant) {
            $locale = $variant->getDefault('_locale');
            if (is_string($locale) && $key === "$family->name.$locale") {
                $locales[] = $locale;
            }
        }
        // Symfony tries the exact route, then the language before the first underscore.
        foreach ($enabledLocales as $locale) {
            if (in_array(explode('_', $locale, 2)[0], $locales, true)) {
                $locales[] = $locale;
            }
        }
        $types = [];
        foreach (array_unique($locales) as $locale) {
            $types[] = json_encode($locale, JSON_THROW_ON_ERROR);
        }
        return $types ? implode(' | ', $types) : 'string';
    }
}
