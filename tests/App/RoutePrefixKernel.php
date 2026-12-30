<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\App;

use Override;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * An application that imports the routes with a prefix in their names, and requires a launch token.
 */
final class RoutePrefixKernel extends TestingKernel
{
    #[Override]
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        parent::registerContainerConfiguration($loader);

        $loader->load(static function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', ['router' => ['resource' => __DIR__.'/routing_prefix.yaml', 'type' => 'yaml']]);
            $container->loadFromExtension('xapi_lrs', ['launch_token' => ['mode' => 'enforce']]);
        });
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/XApiLrsBundle/cache/route_prefix';
    }
}
