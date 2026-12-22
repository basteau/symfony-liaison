<?php

declare(strict_types=1);

require __DIR__ . '/../../../vendor/autoload.php';

use Kuleuven\Liaison\Generation\RouteDefinitions;
use Kuleuven\Liaison\Generation\RouteFamily;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

$collection = new RouteCollection();
$collection->add('item', new Route('/items/{id}', ['id' => 'home']));
$collection->add('named', new Route('/{query}/{fragment}'));
$collection->add(
    'host',
    new Route(
        '/items/{id}',
        requirements: ['id' => '\d+', 'tenant' => '[a-z]+'],
        host: '{tenant}.example.test',
        schemes: ['https'],
    ),
);
$collection->add('localized.en', new Route('/items/{id}', ['_canonical_route' => 'localized', '_locale' => 'en']));
$collection->add('localized.fr', new Route('/articles/{id}', ['_canonical_route' => 'localized', '_locale' => 'fr']));
$context = new RequestContext('/sub', 'GET', 'origin.test', 'http', 8080, 8443);
$generator = new UrlGenerator($collection, $context, defaultLocale: 'en');
$cases = [];
foreach ([
    ['item', [], []],
    ['item', ['id' => 'a b-é'], ['query' => ['filter' => ['q' => 'a+b'], 'page' => 2], 'fragment' => 'résumé']],
    ['named', ['query' => 'real', 'fragment' => 'variables'], ['query' => ['x' => true], 'fragment' => 'end']],
    ['host', ['id' => '42', 'tenant' => 'team'], []],
    ['localized', ['id' => '42'], ['locale' => 'fr']],
    ['localized', ['id' => '42'], ['locale' => 'fr_CA']],
] as [$name, $params, $options]) {
    $family = [];
    $variables = [];
    foreach ($collection->all() as $key => $route) {
        if (($route->getDefault('_canonical_route') ?? $key) === $name) {
            $family[$key] = (new RouteDefinitions())->normalize($route);
            $variables = array_keys(RouteFamily::variables($route));
        }
    }
    $wire = $params;
    foreach ($options as $key => $value) {
        $wire['_' . $key] = $value;
    }
    $cases[] = [
        'endpoint' => [
            'name' => $name,
            'method' => 'get',
            'capability' => 'page',
            'variables' => $variables,
            'localized' => $name === 'localized',
            'routes' => $family,
        ],
        'params' => $params ?: (object) [],
        'options' => $options ?: (object) [],
        'path' => $generator->generate($name, $wire),
        'url' => $generator->generate($name, $wire, UrlGenerator::ABSOLUTE_URL),
    ];
}
echo json_encode($cases, JSON_THROW_ON_ERROR);
