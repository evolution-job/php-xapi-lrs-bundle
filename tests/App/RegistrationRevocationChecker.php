<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\App;

use XApi\LrsBundle\LaunchToken\LaunchToken;
use XApi\LrsBundle\LaunchToken\LaunchTokenRevocationCheckerInterface;

final readonly class RegistrationRevocationChecker implements LaunchTokenRevocationCheckerInterface
{
    public const string REVOKED_REGISTRATION = '666';

    public function isRevoked(LaunchToken $launchToken): bool
    {
        return self::REVOKED_REGISTRATION === $launchToken->registration;
    }
}
