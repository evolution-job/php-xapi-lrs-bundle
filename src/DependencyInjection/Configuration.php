<?php

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\DependencyInjection;

use InvalidArgumentException;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use XApi\LrsBundle\LaunchToken\LaunchTokenMode;
use XApi\LrsBundle\Service\DocumentContentTypeChecker;

/**
 * @author Christian Flothmann <christian.flothmann@xabbuh.de>
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('xapi');

        $treeBuilder
            ->getRootNode()
            ->beforeNormalization()
            ->ifTrue(static fn(array $v): bool => isset($v['type']) && $v['type'] === 'orm' && !isset($v['object_manager_service']))
            ->thenInvalid('You need to configure the object manager service when the repository type is "mongodb" or "orm".')
            ->end()
            ->children()
                ->enumNode('type')
                    ->isRequired()
                    ->values(['in_memory', 'mongodb', 'orm'])
                    ->end()
                ?->scalarNode('object_manager_service')
                ->end()
                ->arrayNode('allowed_origins')
                    ->scalarPrototype()->end()
                    ->defaultValue(['self'])
                    ->beforeNormalization()
                    ->ifString()
                    ->then(static fn(string $value): array => [$value])
                    ->end()
                    ->validate()
                    ->always(function (array $values): array {
                        foreach ($values as $value) {
                            if (!filter_var($value, FILTER_VALIDATE_URL)) {
                                throw new InvalidArgumentException(sprintf('Invalid domain "%s".', $value));
                            }
                            
                            $domain = parse_url($value, PHP_URL_HOST);
                            if (!filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                                throw new InvalidArgumentException(sprintf('Invalid domain "%s".', $value));
                            }
                        }

                        return $values;
                    })
                    ->end()
                ->end()
                ->arrayNode('document_content_types')
                    ->info('Media types allowed for the State and Profile documents.')
                    ->scalarPrototype()->end()
                    ->defaultValue(DocumentContentTypeChecker::DEFAULT_CONTENT_TYPES)
                    ->validate()
                    ->always(static function (array $values): array {
                        foreach ($values as $value) {
                            if (!is_string($value) || 1 !== preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+$~iD', $value)) {
                                throw new InvalidArgumentException(sprintf('Invalid media type "%s".', is_string($value) ? $value : get_debug_type($value)));
                            }
                        }

                        return array_map(strtolower(...), $values);
                    })
                    ->end()
                ->end()
                ->arrayNode('launch_token')
                    ->info('Signed token, limited to one agent and one registration, given to the activities by the "auth" launch parameter.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('mode')
                            ->info('"report" logs the requests without a valid token, "enforce" refuses them.')
                            ->values(array_column(LaunchTokenMode::cases(), 'value'))
                            ->defaultValue(LaunchTokenMode::Disabled->value)
                        ->end()
                        ->integerNode('lifetime')
                            ->info('In seconds.')
                            ->min(60)
                            ->defaultValue(43200)
                        ->end()
                        ->scalarNode('revocation_checker')
                            ->info('Service that implements LaunchTokenRevocationCheckerInterface, to refuse a token before its expiration.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('secret')
                            ->cannotBeEmpty()
                            ->defaultValue('%kernel.secret%')
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
