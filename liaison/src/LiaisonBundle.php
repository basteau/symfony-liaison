<?php

declare(strict_types=1);

namespace Basteau\Liaison;

use Basteau\Liaison\Generation\ContractGenerator;
use Basteau\Liaison\Generation\GenerateCommand;
use Basteau\Liaison\Runtime\AssetVersion;
use Basteau\Liaison\Runtime\DevTools;
use Basteau\Liaison\Runtime\DocumentRenderer;
use Basteau\Liaison\Runtime\ErrorPageSubscriber;
use Basteau\Liaison\Runtime\FieldCheck;
use Basteau\Liaison\Runtime\LiaisonSubscriber;
use Basteau\Liaison\Runtime\LiveValidation;
use Basteau\Liaison\Runtime\MultipartPayload;
use Basteau\Liaison\Runtime\SsrRenderer;
use Basteau\Liaison\Runtime\ValidationSubscriber;
use Basteau\Liaison\Runtime\VisitSubscriber;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Security\Csrf\SameOriginCsrfTokenManager;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

final class LiaisonBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition
            ->rootNode()
            ->children()
            ->booleanNode('encrypt_history')
            ->defaultFalse()
            ->end()
            ->booleanNode('devtools')
            ->info('Record requests for the Inertia browser extension. Defaults to on in debug mode, except in tests.')
            ->defaultNull()
            ->end()
            ->scalarNode('csrf_id')
            ->defaultNull()
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('template')
            ->defaultValue('@Liaison/app.html.twig')
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('entrypoints_file')
            ->defaultValue('%kernel.project_dir%/public/liaison/entrypoints.json')
            ->end()
            ->scalarNode('frontend_dir')
            ->defaultValue('frontend')
            ->cannotBeEmpty()
            ->end()
            ->arrayNode('dto_dirs')
            ->defaultValue([])
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->arrayNode('page_dirs')
            ->defaultValue([])
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->scalarNode('error_page')
            ->defaultNull()
            ->cannotBeEmpty()
            ->end()
            ->arrayNode('analysis_dirs')
            ->defaultValue(['src'])
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->arrayNode('translations')
            ->children()
            ->arrayNode('domains')
            ->isRequired()
            ->requiresAtLeastOneElement()
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->arrayNode('keys_patterns')
            ->isRequired()
            ->requiresAtLeastOneElement()
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->end()
            ->end()
            ->arrayNode('ssr')
            ->addDefaultsIfNotSet()
            ->treatTrueLike(['enabled' => true])
            ->treatFalseLike(['enabled' => false])
            ->beforeNormalization()
            ->ifArray()
            ->then(static fn(array $ssr): array => $ssr + ['enabled' => true])
            ->end()
            ->children()
            ->booleanNode('enabled')
            ->defaultFalse()
            ->end()
            ->scalarNode('url')
            ->cannotBeEmpty()
            ->defaultValue('http://127.0.0.1:13714')
            ->end()
            ->floatNode('timeout')
            ->min(0.01)
            ->defaultValue(1.0)
            ->end()
            ->end()
            ->end()
            ->end();
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(SharedProps::class)->addTag('liaison.shared_props');

        $services = $configurator->services();
        /** @var array{enabled:bool,url:string,timeout:float} $ssr */
        $ssr = $config['ssr'];
        $services
            ->set(DoctorCommand::class)
            ->args([
                service(AssetVersion::class),
                service(SsrRenderer::class),
                $ssr['enabled'],
            ])
            ->tag('console.command');
        $services->set(SsrRenderer::class)->args([
            $ssr['url'],
            service('http_client')->nullOnInvalid(),
            service('logger')->nullOnInvalid(),
            $ssr['timeout'],
        ]);

        $csrfId = (string) ($config['csrf_id'] ?? 'liaison');
        $csrf = service('security.csrf.token_manager');
        if ($config['csrf_id'] === null) {
            // Symfony remembers the double-submit strategy by cookie name across all Twig token IDs.
            $services->set('liaison.csrf', SameOriginCsrfTokenManager::class)->args([
                '$requestStack' => service('request_stack'),
                '$logger' => service('logger')->nullOnInvalid(),
                '$cookieName' => 'liaison-csrf',
            ]);
            $csrf = service('liaison.csrf');
        }

        $services->set(AssetVersion::class)->args([
            $config['entrypoints_file'],
            $container->getParameter('kernel.environment') === 'prod',
        ]);
        $services->set(DocumentRenderer::class)->args([
            service('twig'),
            $csrf,
            service(SsrRenderer::class),
            service(AssetVersion::class),
            $csrfId,
            $config['template'],
            $ssr['enabled'],
        ]);
        $services->set(Liaison::class)->args([
            service('request_stack'),
            service('serializer'),
            service(DocumentRenderer::class),
            service(AssetVersion::class),
            tagged_iterator('liaison.shared_props'),
            service('logger')->nullOnInvalid(),
            $config['encrypt_history'],
            service(DevTools::class)->nullOnInvalid(),
        ]);
        // Entries hold page props of every user, so never record outside debug mode.
        $record = (bool) ($config['devtools'] ?? $container->getParameter('kernel.environment') !== 'test');
        if ($record && $container->getParameter('kernel.debug')) {
            $services
                ->set(DevTools::class)
                ->args([
                    service('router'),
                    service(ProjectLayout::class),
                    '%kernel.project_dir%',
                    '%kernel.cache_dir%/liaison_devtools',
                    service('logger')->nullOnInvalid(),
                ])
                ->tag('kernel.event_subscriber');
        }
        // Symfony's exception page is more useful while debugging.
        if ($config['error_page'] !== null && !$container->getParameter('kernel.debug')) {
            $services
                ->set(ErrorPageSubscriber::class)
                ->args([service(Liaison::class), $config['error_page'], service('logger')->nullOnInvalid()])
                ->tag('kernel.event_subscriber');
        }

        $services
            ->set(LiaisonSubscriber::class)
            ->args([
                $csrf,
                service('serializer'),
                $csrfId,
                service('validator'),
                // A cookie name of its own keeps this check apart from the strategy that Symfony remembers for writes.
                inline_service(SameOriginCsrfTokenManager::class)->args([
                    '$requestStack' => service('request_stack'),
                    '$logger' => service('logger')->nullOnInvalid(),
                    '$cookieName' => 'liaison-live',
                ]),
            ])
            ->tag('kernel.event_subscriber');
        $names = service('serializer.name_converter.metadata_aware')->nullOnInvalid();
        $services
            ->set(LiveValidation::class)
            ->args([
                service('argument_resolver.request_payload'),
                service('validator'),
                inline_service(FieldCheck::class)->args([service('serializer'), service('validator'), $names]),
                $names,
            ])
            ->tag('kernel.event_subscriber');
        $services->set(MultipartPayload::class)->tag('serializer.normalizer', ['priority' => 1000]);
        $services->set(VisitSubscriber::class)->tag('kernel.event_subscriber');
        $services
            ->set(ValidationSubscriber::class)
            ->args([
                service('router'),
                service('serializer.name_converter.metadata_aware')->nullOnInvalid(),
            ])
            ->tag('kernel.event_subscriber');

        $services->set(ProjectLayout::class)->args([
            $config['frontend_dir'],
            $config['dto_dirs'],
            $config['page_dirs'],
            $config['translations'] ?? null,
            $config['analysis_dirs'],
            $config['error_page'],
        ]);
        $services
            ->set(InstallCommand::class)
            ->args(['%kernel.project_dir%', service(ProjectLayout::class)])
            ->tag('console.command');
        $services->set(ContractGenerator::class)->args([
            service(ProjectLayout::class),
            '%kernel.project_dir%',
            service('serializer.mapping.class_metadata_factory'),
            service('serializer.name_converter.metadata_aware')->nullOnInvalid(),
            tagged_locator('liaison.shared_props'),
            service('validator'),
        ]);
        $services
            ->set(GenerateCommand::class)
            ->args([
                service('router'),
                '%kernel.project_dir%',
                '%kernel.default_locale%',
                service(ProjectLayout::class),
                service(ContractGenerator::class),
                '%kernel.enabled_locales%',
                isset($config['translations']) ? service('translator')->nullOnInvalid() : null,
            ])
            ->tag('console.command');
    }
}
