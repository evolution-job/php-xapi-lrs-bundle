<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\LaunchToken;

/**
 * Implemented by the application, to refuse a launch token before its expiration.
 *
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
interface LaunchTokenRevocationCheckerInterface
{
    /**
     * Called for each request that has a valid token.
     */
    public function isRevoked(LaunchToken $launchToken): bool;
}
