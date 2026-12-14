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
            ->defaultValue('submit')
            ->cannotBeEmpty()
            ->end()
            ->booleanNode('double_submit')
            ->defaultFalse()
            ->end()
            ->scalarNode('template')
            ->defaultValue('@Liaison/app.html.twig')
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('version')
            ->defaultValue('')
            ->end()
            ->scalarNode('entrypoints_file')
            ->defaultValue('%kernel.project_dir%/public/build/entrypoints.json')
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('frontend_dir')
            ->defaultValue('frontend')
            ->cannotBeEmpty()
            ->end()
            ->scalarNode('generated_dir')
            ->defaultNull()
            ->end()
            ->arrayNode('dto_dirs')
            ->defaultValue(['src/Dto/Frontend'])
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
            ->arrayNode('namespaces')
            ->normalizeKeys(false)
            ->useAttributeAsKey('prefix')
            ->defaultValue(['*' => 'App'])
            ->requiresAtLeastOneElement()
            ->scalarPrototype()
            ->cannotBeEmpty()
            ->end()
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

        $services->set(AssetVersion::class)->args([$config['version'], $config['entrypoints_file']]);
        $services->set(DocumentOptions::class)->args([
            $config['csrf_id'],
            $config['template'],
            $config['ssr'],
            $config['double_submit'],
        ]);
        $services->set(DocumentRenderer::class)->args([
            service('twig'),
            service('security.csrf.token_manager'),
            service(SsrRenderer::class),
            service(DocumentOptions::class),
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
                service('security.csrf.token_manager'),
                service('serializer'),
                $config['csrf_id'],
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
            $config['namespaces'],
        ]);
        $services
            ->set(InstallCommand::class)
            ->args(['%kernel.project_dir%', service(ProjectLayout::class)])
            ->tag('console.command');

        $services
            ->set(GenerateCommand::class)
            ->args([
                service('router'),
                '%kernel.project_dir%',
                '%kernel.default_locale%',
                service(ProjectLayout::class),
            ])
            ->tag('console.command');
    }
}
