<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\App;

use Override;
use Xabbuh\XApi\Common\Exception\NotFoundException;
use Xabbuh\XApi\Model\Actor;
use Xabbuh\XApi\Model\Statement;
use Xabbuh\XApi\Model\StatementId;
use Xabbuh\XApi\Model\StatementsFilter;
use XApi\Repository\Api\StatementRepositoryInterface;

/**
 * Like the Doctrine repository, it doesn't find a voiding statement by its identifier.
 */
final class InMemoryStatementRepository implements StatementRepositoryInterface
{
    /** @var array<string, Statement> */
    public array $statements = [];

    #[Override]
    public function findStatementById(StatementId $statementId, ?Actor $actor = null): Statement
    {
        $statement = $this->statements[$statementId->getValue()] ?? null;

        if (!$statement instanceof Statement || $statement->isVoidStatement()) {
            throw new NotFoundException('Not found');
        }

        return $statement;
    }

    #[Override]
    public function findStatementsBy(StatementsFilter $statementsFilter, ?Actor $actor = null): array
    {
        return array_values($this->statements);
    }

    #[Override]
    public function findVoidedStatementById(StatementId $voidedStatementId, ?Actor $actor = null): Statement
    {
        throw new NotFoundException('Not found');
    }

    #[Override]
    public function storeStatement(Statement $statement, bool $flush = true): StatementId
    {
        $this->statements[$statement->getId()->getValue()] = $statement;

        return $statement->getId();
    }
}
