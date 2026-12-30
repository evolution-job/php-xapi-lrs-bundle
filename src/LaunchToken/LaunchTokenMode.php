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
 * What to do with the requests sent without a valid launch token.
 *
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
enum LaunchTokenMode: string
{
    /** Tokens are neither created nor checked */
    case Disabled = 'disabled';

    /** The requests are refused */
    case Enforce = 'enforce';

    /** The requests are accepted, and logged */
    case Report = 'report';
}
