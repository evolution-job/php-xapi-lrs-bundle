<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\Service;

use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xabbuh\XApi\Common\Exception\ConflictException;
use Xabbuh\XApi\Common\Exception\NotFoundException;
use Xabbuh\XApi\DataFixtures\AttachmentFixtures;
use Xabbuh\XApi\Model\Account;
use Xabbuh\XApi\Model\Activity;
use Xabbuh\XApi\Model\Agent;
use Xabbuh\XApi\Model\Context;
use Xabbuh\XApi\Model\Definition;
use Xabbuh\XApi\Model\Group;
use Xabbuh\XApi\Model\InverseFunctionalIdentifier;
use Xabbuh\XApi\Model\IRI;
use Xabbuh\XApi\Model\IRL;
use Xabbuh\XApi\Model\LanguageMap;
use Xabbuh\XApi\Model\Result;
use Xabbuh\XApi\Model\Statement;
use Xabbuh\XApi\Model\StatementId;
use Xabbuh\XApi\Model\StatementReference;
use Xabbuh\XApi\Model\SubStatement;
use Xabbuh\XApi\Model\Verb;
use XApi\LrsBundle\Service\StoredStatementChecker;
use XApi\Repository\Api\StatementRepositoryInterface;

final class StoredStatementCheckerTest extends TestCase
{
    private const string OTHER_STATEMENT = '39e24cc4-69af-4b01-a824-1fdc6ea8a3af';

    #[DataProvider('provideSameStatements')]
    public function testTheSameStatementIsRecognized(Statement $stored, Statement $statement): void
    {
        self::assertTrue($this->check($stored, $statement));
        self::assertTrue($this->check($statement, $stored));
    }

    /**
     * @return iterable<string, array{Statement, Statement}>
     */
    public static function provideSameStatements(): iterable
    {
        $statement = self::statement();

        yield 'identical' => [$statement, self::statement()];
        yield 'authority' => [$statement->withAuthority(self::agent('LRS')), $statement];
        yield 'verb display' => [$statement->withVerb(self::verb('passed', ['fr' => 'a réussi', 'en' => 'passed'])), $statement];
        yield 'activity definition' => [
            $statement->withObject(new Activity(IRI::fromString('https://example.org/activity'), new Definition(LanguageMap::create(['en' => 'Name'])))),
            $statement,
        ];
        yield 'name of the agent' => [$statement->withActor(self::agent('1', 'Name')), $statement];
        yield 'details of the context' => [$statement->withContext(new Context()->withRegistration('123')->withPlatform('p')), $statement];
        yield 'milliseconds' => [
            $statement->withCreated(new DateTime('2026-12-30T10:00:00Z')),
            $statement->withCreated(new DateTime('2026-12-30T12:00:00.123+02:00')),
        ];
        yield 'sub-statement' => [
            $statement->withObject(new SubStatement(self::agent('2', 'Name'), self::verb('failed', ['en' => 'failed']), new StatementReference(StatementId::fromString(self::OTHER_STATEMENT)))),
            $statement->withObject(new SubStatement(self::agent('2'), self::verb('failed'), new StatementReference(StatementId::fromString(self::OTHER_STATEMENT)))),
        ];
        yield 'group without identifier' => [$statement->withActor(new Group(name: 'Team')), $statement->withActor(new Group(name: 'Team'))];
    }

    #[DataProvider('provideOtherStatements')]
    public function testAnotherStatementIsAConflict(Statement $statement): void
    {
        $this->expectException(ConflictException::class);

        $this->check(self::statement(), $statement);
    }

    /**
     * @return iterable<string, array{Statement}>
     */
    public static function provideOtherStatements(): iterable
    {
        $statement = self::statement();

        yield 'agent' => [$statement->withActor(self::agent('2'))];
        yield 'home page of the agent' => [$statement->withActor(self::agent('1', homePage: 'https://example.com'))];
        yield 'group' => [$statement->withActor(new Group(name: 'Team'))];
        yield 'verb' => [$statement->withVerb(self::verb('failed'))];
        yield 'activity' => [$statement->withObject(new Activity(IRI::fromString('https://example.org/other')))];
        yield 'type of the object' => [$statement->withObject(self::agent('1'))];
        yield 'result' => [$statement->withResult(new Result(success: false))];
        yield 'no result' => [$statement->withResult()];
        yield 'registration' => [$statement->withContext(new Context()->withRegistration('124'))];
        yield 'no context' => [$statement->withContext()];
        yield 'timestamp' => [$statement->withCreated(new DateTime('2026-12-30T10:00:01Z'))];
        yield 'attachment' => [$statement->withAttachments([AttachmentFixtures::getTextAttachment()])];
    }

    public function testANewStatementIsNotStored(): void
    {
        self::assertFalse($this->check(null, self::statement()));
        self::assertFalse($this->check(null, self::voidingStatement()));
    }

    public function testAVoidingStatementIsRecognized(): void
    {
        self::assertTrue($this->check(self::voidingStatement(), self::voidingStatement()));
    }

    public function testAVoidingStatementOfAnotherStatementIsAConflict(): void
    {
        $this->expectException(ConflictException::class);

        $this->check(self::voidingStatement(), self::voidingStatement('5c0c3a1e-3a0f-4d0f-9d53-3a52c6a3a6ab'));
    }

    public function testAVoidingStatementWithTheIdOfAnotherStatementIsAConflict(): void
    {
        $this->expectException(ConflictException::class);

        $this->check(self::statement(), self::voidingStatement());
    }

    private static function agent(string $accountName, ?string $name = null, string $homePage = 'https://example.org'): Agent
    {
        return new Agent(InverseFunctionalIdentifier::withAccount(new Account($accountName, IRL::fromString($homePage))), $name);
    }

    private function check(?Statement $stored, Statement $statement): bool
    {
        $statementRepository = $this->createStub(StatementRepositoryInterface::class);

        foreach (['findStatementById' => false, 'findVoidedStatementById' => true] as $method => $voiding) {
            $stored instanceof Statement && $voiding === $stored->isVoidStatement()
                ? $statementRepository->method($method)->willReturn($stored)
                : $statementRepository->method($method)->willThrowException(new NotFoundException('Not found'));
        }

        return new StoredStatementChecker($statementRepository)->isStored($statement);
    }

    private static function statement(): Statement
    {
        return new Statement(
            StatementId::fromString('12345678-1234-5678-8234-567812345678'),
            self::agent('1'),
            self::verb('passed'),
            new Activity(IRI::fromString('https://example.org/activity')),
            new Result(success: true),
            created: new DateTime('2026-12-30T10:00:00Z'),
            context: new Context()->withRegistration('123')
        );
    }

    /**
     * @param array<string, string>|null $display
     */
    private static function verb(string $name, ?array $display = null): Verb
    {
        return new Verb(
            IRI::fromString('http://adlnet.gov/expapi/verbs/'.$name),
            null === $display ? null : LanguageMap::create($display)
        );
    }

    private static function voidingStatement(string $voidedStatement = self::OTHER_STATEMENT): Statement
    {
        return self::statement()
            ->withVerb(Verb::createVoidVerb())
            ->withObject(new StatementReference(StatementId::fromString($voidedStatement)));
    }
}
