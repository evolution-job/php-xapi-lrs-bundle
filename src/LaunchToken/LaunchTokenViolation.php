<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\LaunchToken;

use Symfony\Component\HttpFoundation\Response;

/**
 * Why a request is not covered by a launch token.
 *
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
enum LaunchTokenViolation: string
{
    case AgentMismatch = 'agent mismatch';

    case Expired = 'expired';

    case Invalid = 'invalid';

    case Missing = 'missing';

    case ReadOnlyResource = 'read-only resource';

    case RegistrationMismatch = 'registration mismatch';

    case Revoked = 'revoked';

    case VoidedStatementMismatch = 'voided statement mismatch';

    public function getStatusCode(): int
    {
        return match ($this) {
            self::Expired,
            self::Invalid,
            self::Missing,
            self::Revoked                 => Response::HTTP_UNAUTHORIZED,
            self::AgentMismatch,
            self::ReadOnlyResource,
            self::RegistrationMismatch,
            self::VoidedStatementMismatch => Response::HTTP_FORBIDDEN,
        };
    }
}
