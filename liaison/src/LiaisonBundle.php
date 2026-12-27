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
            ->info(
                "Encrypt inertia's history state. Protects page props only together with the steps in docs/security.md.",
            )
            ->defaultFalse()
            ->end()
            ->booleanNode('devtools')
            ->info(
                'Record requests for the inertia devtools. Defaults to on in debug mode, except in tests. Never records outside debug mode.',
            )
            ->defaultNull()
            ->end()
            ->scalarNode('csrf_id')
            ->info('Token ID for session tokens. When unset, liaison checks the origin of the request.')
            ->defaultNull()
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('template')
            ->info('Twig template of the HTML document.')
            ->defaultValue('@Liaison/app.html.twig')
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('entrypoints_file')
            ->info('Absolute path of the asset manifest.')
            ->defaultValue('%kernel.project_dir%/public/liaison/entrypoints.json')
            ->end()
            ->scalarNode('frontend_dir')
            ->info('Frontend directory, relative to the project.')
            ->defaultValue('frontend')
            ->cannotBeEmpty()
            ->end()
            ->arrayNode('dto_dirs')
            ->info(
                'PHP directories whose classes and backed enums always get a type, also when no endpoint or page uses them. * matches one directory name.',
            )
            ->defaultValue([])
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->arrayNode('page_dirs')
            ->info(
                'Directories that contain page components. Defaults to pages/ in frontend_dir. * matches one directory name, which starts the page name.',
            )
            ->defaultValue([])
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->scalarNode('error_page')
            ->info('Page component that receives the status when a page load fails outside debug mode.')
            ->defaultNull()
            ->cannotBeEmpty()
            ->end()
            ->arrayNode('analysis_dirs')
            ->info('Existing PHP directories that contain render() and addFlash() calls. No wildcards.')
            ->defaultValue(['src'])
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->arrayNode('translations')
            ->info('Messages to export to the frontend. Anyone can read them.')
            ->children()
            ->arrayNode('domains')
            ->info('Translation domains, without +intl-icu.')
            ->isRequired()
            ->requiresAtLeastOneElement()
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->arrayNode('keys_patterns')
            ->info('Keys to export. * matches any text and a leading ! excludes keys.')
            ->isRequired()
            ->requiresAtLeastOneElement()
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->end()
            ->end()
            ->arrayNode('ssr')
            ->info('Server rendering. true uses the defaults below.')
            ->addDefaultsIfNotSet()
            ->treatTrueLike(['enabled' => true])
            ->treatFalseLike(['enabled' => false])
            ->beforeNormalization()
            ->ifArray()
            ->then(static fn(array $ssr): array => $ssr + ['enabled' => true])
            ->end()
            ->children()
            ->booleanNode('enabled')
            ->info(
                'Render every page on the server, unless render() says otherwise. On if you set any other ssr option.',
            )
            ->defaultFalse()
            ->end()
            ->scalarNode('url')
            ->info('Private URL of the renderer, without /render.')
            ->cannotBeEmpty()
            ->defaultValue('http://127.0.0.1:13714')
            ->end()
            ->floatNode('timeout')
            ->info('Seconds for one render, including time in the queue.')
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
