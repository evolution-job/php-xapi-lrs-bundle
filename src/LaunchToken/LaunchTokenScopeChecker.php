<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\LaunchToken;

use Symfony\Component\HttpFoundation\Request;
use Xabbuh\XApi\Common\Exception\BadRequestException;
use Xabbuh\XApi\Model\Actor;
use Xabbuh\XApi\Model\State;
use Xabbuh\XApi\Model\Statement;
use XApi\LrsBundle\App\XapiRoute;
use XApi\LrsBundle\Service\ProfileRequestParser;

/**
 * Compares the agent and the registration of a request with those of its launch token.
 *
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final readonly class LaunchTokenScopeChecker
{
    public function __construct(private ProfileRequestParser $profileRequestParser) { }

    public function check(LaunchToken $launchToken, Request $request): ?LaunchTokenViolation
    {
        $state = $request->attributes->get('state');
        if ($state instanceof State) {
            return $this->checkRegistration($launchToken, $state->getRegistrationId())
                ?? $this->checkAgent($launchToken, $state->getAgent());
        }

        foreach ($this->getStatements($request) as $statement) {
            $violation = $this->checkRegistration($launchToken, $statement->getContext()?->getRegistration())
                ?? $this->checkAgent($launchToken, $statement->getActor());

            if ($violation instanceof LaunchTokenViolation) {
                return $violation;
            }
        }

        return match (XapiRoute::name($request)) {
            XapiRoute::STATEMENT_GET         => $this->checkStatementQuery($launchToken, $request),
            'xapi_lrs.agent.get',
            'xapi_lrs.agent.profile.delete',
            'xapi_lrs.agent.profile.get',
            'xapi_lrs.agent.profile.post',
            'xapi_lrs.agent.profile.put'     => $this->checkAgentQuery($launchToken, $request),
            default                          => null,
        };
    }

    /**
     * Registration of the request itself, whatever its token.
     */
    public function findRegistration(Request $request): ?string
    {
        $state = $request->attributes->get('state');
        if ($state instanceof State) {
            return $state->getRegistrationId();
        }

        foreach ($this->getStatements($request) as $statement) {
            return $statement->getContext()?->getRegistration();
        }

        $registration = $request->query->all()['registration'] ?? null;

        return is_string($registration) ? $registration : null;
    }

    private function checkAgent(LaunchToken $launchToken, ?Actor $actor): ?LaunchTokenViolation
    {
        return $launchToken->agentName === $actor?->getInverseFunctionalIdentifier()?->getAccount()?->getName()
            ? null
            : LaunchTokenViolation::AgentMismatch;
    }

    private function checkAgentQuery(LaunchToken $launchToken, Request $request): ?LaunchTokenViolation
    {
        try {
            return $this->checkAgent($launchToken, $this->profileRequestParser->agent($request));
        } catch (BadRequestException) {
            // Refused by the controller
            return null;
        }
    }

    private function checkRegistration(LaunchToken $launchToken, ?string $registration): ?LaunchTokenViolation
    {
        return $launchToken->registration === $registration ? null : LaunchTokenViolation::RegistrationMismatch;
    }

    private function checkStatementQuery(LaunchToken $launchToken, Request $request): ?LaunchTokenViolation
    {
        // Next page of a query that was already checked: the identifier is random
        if ($request->query->has('moreId')) {
            return null;
        }

        return $this->checkRegistration($launchToken, $this->findRegistration($request))
            ?? ($request->query->has('agent') ? $this->checkAgentQuery($launchToken, $request) : null);
    }

    /**
     * @return Statement[]
     */
    private function getStatements(Request $request): array
    {
        $statement = $request->attributes->get('statement');

        return $statement instanceof Statement ? [$statement] : ($request->attributes->all()['statements'] ?? []);
    }
}
