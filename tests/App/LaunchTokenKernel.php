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
use Psr\Log\LoggerInterface;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\ErrorHandler\BufferingLogger;
use XApi\Repository\Api\StatementRepositoryInterface;

/**
 * The name of the environment is the mode of the launch tokens.
 */
final class LaunchTokenKernel extends TestingKernel
{
    #[Override]
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        parent::registerContainerConfiguration($loader);

        $loader->load(function (ContainerBuilder $container): void {
            $container->loadFromExtension('xapi_lrs', ['launch_token' => [
                'mode'               => $this->environment,
                'revocation_checker' => RegistrationRevocationChecker::class,
            ]]);
            $container->register(RegistrationRevocationChecker::class);

            $container->register(StatementRepositoryInterface::class, InMemoryStatementRepository::class)->setPublic(true);
            $container->register('logger', BufferingLogger::class)->setPublic(true);
            $container->setAlias(LoggerInterface::class, 'logger');
        });
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/XApiLrsBundle/cache/launch_token_'.$this->environment;
    }
}
