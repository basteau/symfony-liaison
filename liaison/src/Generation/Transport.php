<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Basteau\Liaison\Runtime\MappedInput;

/** @internal Determine the binding independently of URL generation. */
final readonly class Transport
{
    public function __construct(
        public string $verb,
        public string $kind,
        public ?MappedInput $input,
    ) {}

    /** A string explains why this export cannot be typed. */
    public static function forFamily(RouteFamily $family): self|string
    {
        $verbs = RouteFamily::verbs($family->route);
        $verb = count($verbs) === 1 ? strtolower($verbs[0]) : null;
        if (!in_array($verb, ['get', 'post', 'patch', 'put', 'delete'], true)) {
            return 'Declare one HTTP method: GET, POST, PUT, PATCH or DELETE.';
        }
        $input = MappedInput::forController($family->controller, $verb);
        if (is_string($input)) {
            return $input;
        }
        if ($input !== null && self::conflicts($input, $family)) {
            return 'Use distinct route and query parameter names.';
        }
        $format = $family->route->getDefault('_format');
        $kind = RouteKind::classify($verb, is_string($format) ? $format : null, $family->controller);
        if ($input?->files && $verb !== 'post') {
            return 'Use POST for file uploads.';
        }
        if ($input?->files && $input->list) {
            return 'Cannot combine a list payload with file uploads.';
        }
        if ($input?->list && $kind !== RouteKind::Json) {
            return 'Use a JSON endpoint for a list payload.';
        }
        return match ($kind) {
            RouteKind::Page => new self($verb, 'page', $input),
            RouteKind::Download => new self($verb, 'download', $input),
            RouteKind::Redirect => new self($verb, 'redirect', $input),
            RouteKind::Json => new self($verb, $verb === 'get' ? 'query' : 'mutation', $input),
            null => $verb === 'get'
                ? 'Declare Response for a page, or a DTO with format: json for request().'
                : 'Declare RedirectResponse for useForm, or a DTO or void with format: json for request().',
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
