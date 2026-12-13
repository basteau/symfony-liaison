<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use Kuleuven\Liaison\Generation\GenerateCommand;
use Kuleuven\Liaison\Runtime\LiaisonSubscriber;
use Kuleuven\Liaison\Runtime\SsrRenderer;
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
        $definition->rootNode()
            ->children()
                ->scalarNode('csrf_id')->defaultValue('submit')->cannotBeEmpty()->end()
                ->booleanNode('double_submit')->defaultFalse()->end()
                ->scalarNode('template')->defaultValue('@Liaison/app.html.twig')->cannotBeEmpty()->end()
                ->scalarNode('version')->defaultValue('')->end()
                ->booleanNode('ssr')->defaultFalse()->end()
                ->scalarNode('ssr_url')->defaultValue('http://127.0.0.1:13714')->end()
                ->floatNode('ssr_timeout')->min(0.01)->defaultValue(1.0)->end()
            ->end();
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(SharedProps::class)->addTag('liaison.shared_props');

        $services = $container->services();
        $services->set(SsrRenderer::class)
            ->args([
                service('http_client')->nullOnInvalid(),
                service('logger')->nullOnInvalid(),
                $config['ssr_url'],
                $config['ssr_timeout'],
            ]);

        $services->set(Liaison::class)
            ->args([
                service('request_stack'),
                service('serializer'),
                service('twig'),
                service('security.csrf.token_manager'),
                service(SsrRenderer::class),
                $config['version'],
                $config['csrf_id'],
                $config['template'],
                '%kernel.project_dir%',
                $config['ssr'],
                $config['double_submit'],
                tagged_iterator('liaison.shared_props'),
            ]);

        $services->set(LiaisonSubscriber::class)
            ->args([
                service('security.csrf.token_manager'),
                service('serializer'),
                service('router'),
                $config['csrf_id'],
                service('serializer.name_converter.metadata_aware')->nullOnInvalid(),
            ])
            ->tag('kernel.event_subscriber');

        $services->set(InstallCommand::class)
            ->args(['%kernel.project_dir%'])
            ->tag('console.command');

        $services->set(GenerateCommand::class)
            ->args([service('router'), '%kernel.project_dir%'])
            ->tag('console.command');
    }
}
