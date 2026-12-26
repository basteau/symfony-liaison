<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Symfony\UX\Router\RouteNormalizer;

/** @internal Render the JavaScript and the type of a single endpoint. */
final class EndpointDefinition
{
    public static function render(RouteFamily $family, Transport $transport, ?string $fields = null): string
    {
        $variables = RouteFamily::variables($family->route);
        $definitions = [];
        foreach ($family->variants as $key => $variant) {
            $definitions[$key] = (new RouteNormalizer())->normalize($variant);
        }
        $endpoint = [
            'name' => $family->name,
            'method' => $transport->verb,
            'variables' => array_keys($variables),
            'localized' => self::localized($family),
            'routes' => $definitions,
        ];
        $data = json_encode($endpoint, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $source = "/* @__PURE__ */ endpoint($data)";

        return $fields === null ? $source : "/* @__PURE__ */ Object.assign($source, { fields: $fields })";
    }

    /**
     * @param list<string> $wire
     * @param list<string> $enabledLocales
     */
    public static function contract(
        RouteFamily $family,
        Transport $transport,
        array $wire,
        array $enabledLocales = [],
    ): string {
        $contract = ['method: ' . json_encode($transport->verb, JSON_THROW_ON_ERROR), ...$wire];
        if (self::localized($family)) {
            $contract[] = 'locale: ' . self::localeType($family, $enabledLocales);
        }

        return '{ ' . implode('; ', $contract) . ' }';
    }

    private static function localized(RouteFamily $family): bool
    {
        foreach ($family->variants as $variant) {
            if ($variant->hasDefault('_locale') || in_array('_locale', $variant->compile()->getVariables(), true)) {
                return true;
            }
        }

        return false;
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
