<?php

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\DependencyInjection;

use Exception;
use Override;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * @author Christian Flothmann <christian.flothmann@xabbuh.de>
 */
final class XApiLrsExtension extends Extension
{
    /**
     * @throws Exception
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $yamlFileLoader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));

        $yamlFileLoader->load('controller.yaml');
        $yamlFileLoader->load('event_listener.yaml');
        $yamlFileLoader->load('factory.yaml');
        $yamlFileLoader->load('serializer.yaml');
        $yamlFileLoader->load('services.yaml');

        $container->setParameter('xapi_lrs_allowed_origins', $config['allowed_origins']);
        $container->setParameter('xapi_lrs_document_content_types', $config['document_content_types']);

        switch ($config['type']) {
            case 'in_memory':
                break;
            case 'mongodb':
                $yamlFileLoader->load('doctrine.yaml');

                $container->setAlias('Doctrine\\Persistence\\ObjectManager', $config['object_manager_service']);
                $container->setAlias('XApi\\Repository\\Api\\ActivityRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\ActivityRepository');
                $container->setAlias('XApi\\Repository\\Api\\VerbRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\VerbRepository');
                $container->setAlias('XApi\\Repository\\Api\\StateRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\StateRepository');
                $container->setAlias('XApi\\Repository\\Api\\ProfileRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\ProfileRepository');
                $container->setAlias('XApi\\Repository\\Api\\StatementRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\StatementRepository');
                break;
            case 'orm':
                $yamlFileLoader->load('doctrine.yaml');
                $yamlFileLoader->load('orm.yaml');

                $container->setAlias('Doctrine\\Persistence\\ObjectManager', $config['object_manager_service']);
                $container->setAlias('XApi\\Repository\\Api\\ActivityRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\ActivityRepository');
                $container->setAlias('XApi\\Repository\\Api\\VerbRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\VerbRepository');
                $container->setAlias('XApi\\Repository\\Api\\StateRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\StateRepository');
                $container->setAlias('XApi\\Repository\\Api\\ProfileRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\ProfileRepository');
                $container->setAlias('XApi\\Repository\\Api\\StatementRepositoryInterface', 'XApi\\Repository\\Doctrine\\Repository\\StatementRepository');
                break;
        }
    }

    #[Override]
    public function getAlias(): string
    {
        return 'xapi_lrs';
    }
}
