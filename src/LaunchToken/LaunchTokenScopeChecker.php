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
use Xabbuh\XApi\Common\Exception\NotFoundException;
use Xabbuh\XApi\Model\Actor;
use Xabbuh\XApi\Model\State;
use Xabbuh\XApi\Model\Statement;
use Xabbuh\XApi\Model\StatementId;
use Xabbuh\XApi\Model\StatementReference;
use Xabbuh\XApi\Model\Verb;
use XApi\LrsBundle\App\XapiRoute;
use XApi\LrsBundle\Service\ProfileRequestParser;
use XApi\Repository\Api\StatementRepositoryInterface;

/**
 * Compares the agent and the registration of a request with those of its launch token.
 *
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final readonly class LaunchTokenScopeChecker
{
    public function __construct(
        private ProfileRequestParser $profileRequestParser,
        private StatementRepositoryInterface $statementRepository
    ) { }

    public function check(LaunchToken $launchToken, Request $request): ?LaunchTokenViolation
    {
        $state = $request->attributes->get('state');
        if ($state instanceof State) {
            return $this->checkRegistration($launchToken, $state->getRegistrationId())
                ?? $this->checkAgent($launchToken, $state->getAgent());
        }

        $statements = $this->getStatements($request);

        foreach ($statements as $statement) {
            $violation = $this->checkStatement($launchToken, $statement)
                ?? $this->checkVoidedStatement($launchToken, $statement, $statements);

            if ($violation instanceof LaunchTokenViolation) {
                return $violation;
            }
        }

        return match (XapiRoute::name($request)) {
            XapiRoute::STATEMENT_GET           => $this->checkStatementQuery($launchToken, $request),
            // Shared by all the agents
            'xapi_lrs.activity.profile.delete',
            'xapi_lrs.activity.profile.post',
            'xapi_lrs.activity.profile.put'    => LaunchTokenViolation::ReadOnlyResource,
            'xapi_lrs.agent.get',
            'xapi_lrs.agent.profile.delete',
            'xapi_lrs.agent.profile.get',
            'xapi_lrs.agent.profile.post',
            'xapi_lrs.agent.profile.put'       => $this->checkAgentQuery($launchToken, $request),
            default                            => null,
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

    /**
     * Broad on purpose: the storage can compare the verbs without their case or accents.
     */
    private function canVoid(Verb $verb): bool
    {
        $verbId = $verb->getId()->getValue();

        return 1 !== preg_match('/^[!-~]+$/D', $verbId)
            || 0 === strcasecmp($verbId, Verb::createVoidVerb()->getId()->getValue());
    }

    private function checkAgent(LaunchToken $launchToken, ?Actor $actor): ?LaunchTokenViolation
    {
        $account = $actor?->getInverseFunctionalIdentifier()?->getAccount();

        if ($launchToken->agentName !== $account?->getName()) {
            return LaunchTokenViolation::AgentMismatch;
        }

        return in_array($launchToken->agentHomePage, [null, $account->getHomePage()->getValue()], true)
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

    private function checkStatement(LaunchToken $launchToken, Statement $statement): ?LaunchTokenViolation
    {
        return $this->checkRegistration($launchToken, $statement->getContext()?->getRegistration())
            ?? $this->checkAgent($launchToken, $statement->getActor());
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
     * @param Statement[] $statements statements of the same request
     */
    private function checkVoidedStatement(LaunchToken $launchToken, Statement $statement, array $statements): ?LaunchTokenViolation
    {
        $object = $statement->getObject();

        if (!$object instanceof StatementReference || !$this->canVoid($statement->getVerb())) {
            return null;
        }

        $voidedStatement = $this->findStatement($object->getStatementId(), $statements);

        return $voidedStatement instanceof Statement && null === $this->checkStatement($launchToken, $voidedStatement)
            ? null
            : LaunchTokenViolation::VoidedStatementMismatch;
    }

    /**
     * The stored statement first: its identifier can't be used again by the request.
     *
     * @param Statement[] $statements
     */
    private function findStatement(StatementId $statementId, array $statements): ?Statement
    {
        try {
            return $this->statementRepository->findStatementById($statementId);
        } catch (NotFoundException) {
            return array_find(
                $statements,
                static fn (Statement $statement): bool => $statement->getId()?->equals($statementId) ?? false
            );
        }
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
