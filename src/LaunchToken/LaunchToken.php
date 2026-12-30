<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\LaunchToken;

use DateTimeImmutable;

/**
 * Access given to one agent, for one registration, until a date.
 *
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final readonly class LaunchToken
{
    /**
     * @param string $agentName name of the account that identifies the agent
     * @param string|null $agentHomePage home page of this account, null when the token doesn't limit it
     */
    public function __construct(
        public string $registration,
        public string $agentName,
        public DateTimeImmutable $expiresAt,
        public ?string $agentHomePage = null
    ) { }
}
