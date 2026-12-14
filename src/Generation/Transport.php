<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\Runtime\RouteKind;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

/** @internal Determine the binding independently of URL generation. */
final readonly class Transport
{
    public function __construct(
        public ?string $verb,
        public string $capability,
        public ?string $diagnostic = null,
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
        $queries = 0;
        $bodies = 0;
        foreach ($family->controller->getParameters() as $parameter) {
            $queries += count($parameter->getAttributes(MapQueryString::class));
            $bodies += count($parameter->getAttributes(MapRequestPayload::class));
        }
        if (($queries + $bodies) > 1 || ($verb === 'get' ? $bodies : $queries) > 0) {
            return new self(
                $verb,
                'url',
                'Ambiguous mapped inputs; use one mapped query for GET or one mapped body for writes. URL still available.',
            );
        }
        $format = $family->route->getDefault('_format');
        $kind = RouteKind::classify($verb, is_string($format) ? $format : null, $family->controller);
        return match ($kind) {
            RouteKind::Page => new self($verb, 'page'),
            RouteKind::Action => new self($verb, 'form'),
            RouteKind::Json => new self($verb, $verb === 'get' ? 'query' : 'mutation'),
            null => new self(
                $verb,
                'url',
                $verb === 'get'
                    ? 'Declare Response for a page or a concrete DTO with JSON format for useQuery. URL still available.'
                    : strtoupper($verb)
                    . ' returns '
                    . ($family->controller->getReturnType() ?? 'an opaque response')
                    . '; declare RedirectResponse for useForm or a concrete JSON DTO for useMutation. URL still available.',
            ),
        };
    }
}
