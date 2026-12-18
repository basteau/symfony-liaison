<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use Kuleuven\Liaison\Generation\GenerateCommand;
use Kuleuven\Liaison\Runtime\AssetVersion;
use Kuleuven\Liaison\Runtime\DocumentOptions;
use Kuleuven\Liaison\Runtime\DocumentRenderer;
use Kuleuven\Liaison\Runtime\LiaisonSubscriber;
use Kuleuven\Liaison\Runtime\RedirectSubscriber;
use Kuleuven\Liaison\Runtime\SsrRenderer;
use Kuleuven\Liaison\Runtime\ValidationSubscriber;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Security\Csrf\SameOriginCsrfTokenManager;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

final class LiaisonBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition
            ->rootNode()
            ->children()
            ->scalarNode('csrf_id')
            ->defaultNull()
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('template')
            ->defaultValue('@Liaison/app.html.twig')
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('version')
            ->defaultValue('')
            ->end()
            ->scalarNode('entrypoints_file')
            ->defaultValue('%kernel.project_dir%/public/liaison/entrypoints.json')
            ->end()
            ->scalarNode('frontend_dir')
            ->defaultValue('frontend')
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('generated_dir')
            ->defaultNull()
            ->end()
            ->arrayNode('dto_dirs')
            ->defaultValue([])
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->arrayNode('page_dirs')
            ->normalizeKeys(false)
            ->useAttributeAsKey('prefix')
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
            ->end()
            ->booleanNode('translations')
            ->defaultFalse()
            ->end()
            ->booleanNode('ssr')
            ->defaultFalse()
            ->end()
            ->scalarNode('ssr_url')
            ->defaultValue('http://127.0.0.1:13714')
            ->end()
            ->floatNode('ssr_timeout')
            ->min(0.01)
            ->defaultValue(1.0)
            ->end()
            ->end();
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(SharedProps::class)->addTag('liaison.shared_props');

        $services = $configurator->services();
        $services->set(SsrRenderer::class)->args([
            service('http_client')->nullOnInvalid(),
            service('logger')->nullOnInvalid(),
            $config['ssr_url'],
            $config['ssr_timeout'],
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

        $services->set(AssetVersion::class)->args([$config['version'], $config['entrypoints_file']]);
        $services->set(DocumentOptions::class)->args([
            $csrfId,
            $config['template'],
            $config['ssr'],
        ]);
        $services->set(DocumentRenderer::class)->args([
            service('twig'),
            $csrf,
            service(SsrRenderer::class),
            service(DocumentOptions::class),
            service(AssetVersion::class),
        ]);
        $services->set(Liaison::class)->args([
            service('request_stack'),
            service('serializer'),
            service(DocumentRenderer::class),
            service(AssetVersion::class),
            tagged_iterator('liaison.shared_props'),
        ]);

        $services
            ->set(LiaisonSubscriber::class)
            ->args([
                $csrf,
                service('serializer'),
                $csrfId,
            ])
            ->tag('kernel.event_subscriber');
        $services->set(RedirectSubscriber::class)->tag('kernel.event_subscriber');
        $services
            ->set(ValidationSubscriber::class)
            ->args([
                service('router'),
                service('serializer.name_converter.metadata_aware')->nullOnInvalid(),
            ])
            ->tag('kernel.event_subscriber');

        $services->set(ProjectLayout::class)->args([
            $config['frontend_dir'],
            $config['generated_dir'],
            $config['dto_dirs'],
            $config['page_dirs'],
            $config['translations'],
        ]);
        $services
            ->set(GenerateCommand::class)
            ->args([
                service('router'),
                '%kernel.project_dir%',
                '%kernel.default_locale%',
                service(ProjectLayout::class),
                service('serializer.name_converter.metadata_aware')->nullOnInvalid(),
            ])
            ->tag('console.command');
    }
}
