<?php

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace spec\XApi\LrsBundle\Controller;

use PhpSpec\ObjectBehavior;
use Prophecy\Argument;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Xabbuh\XApi\Common\Exception\BadRequestException;
use Xabbuh\XApi\Common\Exception\ConflictException;
use Xabbuh\XApi\Common\Exception\NotFoundException;
use Xabbuh\XApi\DataFixtures\ActorFixtures;
use Xabbuh\XApi\DataFixtures\StatementFixtures;
use Xabbuh\XApi\Model\Statement;
use Xabbuh\XApi\Model\StatementId;
use XApi\LrsBundle\Service\StoredStatementChecker;
use XApi\Repository\Api\StatementRepositoryInterface;


/**
 * @author Christian Flothmann <christian.flothmann@xabbuh.de>
 */
class StatementPutControllerSpec extends ObjectBehavior
{
    public function it_throws_a_BadRequestException_if_a_statement_id_is_not_part_of_a_put_request(StatementRepositoryInterface $statementRepository): void
    {
        $statement = StatementFixtures::getTypicalStatement();
        $request = new Request();

        $this->beConstructedWith($statementRepository, new StoredStatementChecker($statementRepository->getWrappedObject()));

        $this
            ->shouldThrow(BadRequestException::class)
            ->during('putStatements', [$request, $statement]);
    }

    public function it_throws_a_BadRequestException_if_the_given_statement_id_as_part_of_a_put_request_is_not_a_valid_uuid(StatementRepositoryInterface $statementRepository): void
    {
        $statement = StatementFixtures::getTypicalStatement();
        $request = new Request();
        $request->query->set('statementId', 'invalid-uuid');

        $this->beConstructedWith($statementRepository, new StoredStatementChecker($statementRepository->getWrappedObject()));

        $this
            ->shouldThrow(BadRequestException::class)
            ->during('putStatements', [$request, $statement]);
    }

    public function it_stores_a_statement_and_returns_a_204_response_if_the_statement_did_not_exist_before(StatementRepositoryInterface $statementRepository): void
    {
        $statement = StatementFixtures::getTypicalStatement();
        $request = new Request();
        $request->query->set('statementId', $statement->getId()->getValue());

        $statementRepository->findStatementById($statement->getId())->willThrow(new NotFoundException(''));
        $statementRepository->storeStatement($statement)->shouldBeCalled()->willReturn($statement->getId());

        $this->beConstructedWith($statementRepository, new StoredStatementChecker($statementRepository->getWrappedObject()));

        $response = $this->putStatements($request, $statement);

        $response->shouldHaveType(Response::class);
        $response->getStatusCode()->shouldReturn(Response::HTTP_NO_CONTENT);
    }

    public function it_ignores_the_authority_of_the_request(StatementRepositoryInterface $statementRepository): void
    {
        $statement = StatementFixtures::getTypicalStatement()->withAuthority(ActorFixtures::getTypicalAgent());
        $request = new Request();
        $request->query->set('statementId', $statement->getId()->getValue());

        $statementRepository->findStatementById($statement->getId())->willThrow(new NotFoundException(''));
        $statementRepository->storeStatement(Argument::that(static fn(Statement $statement): bool => null === $statement->getAuthority()))
            ->shouldBeCalled()
            ->willReturn($statement->getId());

        $this->beConstructedWith($statementRepository, new StoredStatementChecker($statementRepository->getWrappedObject()));

        $this->putStatements($request, $statement);
    }

    public function it_accepts_again_a_statement_stored_with_an_authority(StatementRepositoryInterface $statementRepository): void
    {
        $statement = StatementFixtures::getTypicalStatement()->withAuthority(ActorFixtures::getTypicalAgent());
        $request = new Request();
        $request->query->set('statementId', $statement->getId()->getValue());

        $statementRepository->findStatementById($statement->getId())->willReturn($statement);
        $statementRepository->storeStatement(Argument::cetera())->shouldNotBeCalled();

        $this->beConstructedWith($statementRepository, new StoredStatementChecker($statementRepository->getWrappedObject()));

        $this->putStatements($request, $statement)->getStatusCode()->shouldReturn(Response::HTTP_NO_CONTENT);
    }

    public function it_throws_a_ConflictException_if_the_id_parameter_and_the_statement_id_do_not_match_during_a_put_request(StatementRepositoryInterface $statementRepository): void
    {
        $statement = StatementFixtures::getTypicalStatement();
        $statementId = StatementId::fromString('39e24cc4-69af-4b01-a824-1fdc6ea8a3af');
        $request = new Request();
        $request->query->set('statementId', $statementId->getValue());

        $this->beConstructedWith($statementRepository, new StoredStatementChecker($statementRepository->getWrappedObject()));

        $this
            ->shouldThrow(ConflictException::class)
            ->during('putStatements', [$request, $statement]);
    }

    public function it_uses_id_parameter_in_put_request_if_statement_id_is_null(StatementRepositoryInterface $statementRepository): void
    {
        $statement = StatementFixtures::getTypicalStatement();

        $statementId = $statement->getId();
        $request = new Request();
        $request->query->set('statementId', $statementId->getValue());

        $statementRepository->findStatementById($statementId)->shouldBeCalled()->willReturn($statement);

        $this->beConstructedWith($statementRepository, new StoredStatementChecker($statementRepository->getWrappedObject()));

        $statement = $statement->withId();
        $this->putStatements($request, $statement);
    }

    public function it_does_not_override_an_existing_statement(StatementRepositoryInterface $statementRepository): void
    {
        $statement = StatementFixtures::getTypicalStatement();
        $request = new Request();
        $request->query->set('statementId', $statement->getId()->getValue());

        $statementRepository->findStatementById($statement->getId())->willReturn($statement);
        $statementRepository->storeStatement($statement, true)->shouldNotBeCalled();

        $this->beConstructedWith($statementRepository, new StoredStatementChecker($statementRepository->getWrappedObject()));

        $this->putStatements($request, $statement);
    }

    public function it_throws_a_ConflictException_if_an_existing_statement_with_the_same_id_is_not_equal_during_a_put_request(StatementRepositoryInterface $statementRepository): void
    {
        $statement = StatementFixtures::getTypicalStatement();
        $existingStatement = StatementFixtures::getAttachmentStatement()->withId($statement->getId());
        $request = new Request();
        $request->query->set('statementId', $statement->getId()->getValue());

        $statementRepository->findStatementById($statement->getId())->willReturn($existingStatement);

        $this->beConstructedWith($statementRepository, new StoredStatementChecker($statementRepository->getWrappedObject()));

        $this
            ->shouldThrow(ConflictException::class)
            ->during('putStatements', [$request, $statement]);
    }
}
