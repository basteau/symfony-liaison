<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Basteau\Liaison\Runtime\MappedInput;

/** @internal Determine the binding independently of URL generation. */
final readonly class Transport
{
    public function __construct(
        public ?string $verb,
        public string $capability,
        public ?string $diagnostic = null,
        public ?MappedInput $input = null,
    ) {}

    public static function forFamily(RouteFamily $family): self
    {
        $verbs = RouteFamily::verbs($family->route);
        $verb = count($verbs) === 1 ? strtolower($verbs[0]) : null;
        if (!in_array($verb, ['get', 'post', 'patch', 'put', 'delete'], true)) {
            return new self(
                $verb,
                'url',
                'Declare one supported HTTP verb for a typed transport. URL still available.',
            );
        }
        $input = MappedInput::forController($family->controller, $verb);
        if (is_string($input)) {
            return new self($verb, 'url', "$input URL still available.");
        }
        if ($input !== null && self::conflicts($input, $family)) {
            return new self($verb, 'url', 'Use distinct route and query parameter names. URL still available.');
        }
        $format = $family->route->getDefault('_format');
        $kind = RouteKind::classify($verb, is_string($format) ? $format : null, $family->controller);
        if ($input?->list && $kind !== RouteKind::Json) {
            return new self($verb, 'url', 'Use a JSON endpoint for a list payload. URL still available.');
        }
        if ($kind === RouteKind::Json && $input?->files) {
            return new self(
                $verb,
                'url',
                'Return RedirectResponse and use useForm to upload files. URL still available.',
            );
        }
        return match ($kind) {
            RouteKind::Page => new self($verb, 'page', input: $input),
            RouteKind::Action => new self($verb, 'form', input: $input),
            RouteKind::Json => new self($verb, $verb === 'get' ? 'query' : 'mutation', input: $input),
            null => new self(
                $verb,
                'url',
                $verb === 'get'
                    ? 'Declare Response for a page, or a DTO with format: json for request(). URL still available.'
                    : strtoupper($verb)
                    . ' returns '
                    . ($family->controller->getReturnType() ?? 'an opaque response')
                    . '; declare RedirectResponse for useForm, or a DTO or void with format: json for request(). URL still available.',
            ),
        };
    }

    private static function conflicts(MappedInput $input, RouteFamily $family): bool
    {
        $variables = RouteFamily::variables($family->route);
        foreach ($input->query as $key => $parameter) {
            if (isset($variables[$key]) || isset($variables[$parameter->name])) {
                return true;
            }
        }

        return $input->key !== null && isset($variables[$input->key]);
    }
}
