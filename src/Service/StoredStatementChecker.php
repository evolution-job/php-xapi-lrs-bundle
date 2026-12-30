<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Service;

use Xabbuh\XApi\Common\Exception\ConflictException;
use Xabbuh\XApi\Common\Exception\NotFoundException;
use Xabbuh\XApi\Model\Activity;
use Xabbuh\XApi\Model\Actor;
use Xabbuh\XApi\Model\InverseFunctionalIdentifier;
use Xabbuh\XApi\Model\Result;
use Xabbuh\XApi\Model\Statement;
use Xabbuh\XApi\Model\StatementObject;
use Xabbuh\XApi\Model\SubStatement;
use XApi\Repository\Api\StatementRepositoryInterface;

/**
 * Recognizes a statement that was already sent, for example by a client that didn't get the response.
 *
 * Only what makes the statement is compared. The names, the displays, the definitions and the details of
 * the context are not: the repository can share them between several statements.
 *
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final readonly class StoredStatementChecker
{
    public function __construct(private StatementRepositoryInterface $statementRepository) { }

    /**
     * @throws ConflictException when another statement has the same identifier
     */
    public function isStored(Statement $statement): bool
    {
        $storedStatement = $this->findStoredStatement($statement);

        if (!$storedStatement instanceof Statement) {
            return false;
        }

        if (!$this->isSameStatement($storedStatement, $statement)) {
            throw new ConflictException('The new statement is not equal to an existing statement with the same id.');
        }

        return true;
    }

    private function findStoredStatement(Statement $statement): ?Statement
    {
        try {
            return $this->statementRepository->findStatementById($statement->getId());
        } catch (NotFoundException) {
            if (!$statement->isVoidStatement()) {
                return null;
            }
        }

        // The voiding statements are only found by this method
        try {
            return $this->statementRepository->findVoidedStatementById($statement->getId());
        } catch (NotFoundException) {
            return null;
        }
    }

    /**
     * @return string[]
     */
    private function getAttachmentHashes(Statement $statement): array
    {
        $hashes = [];

        foreach ($statement->getAttachments() ?? [] as $attachment) {
            $hashes[] = $attachment->getSha2();
        }

        sort($hashes);

        return $hashes;
    }

    private function isSameActor(Actor $first, Actor $second): bool
    {
        $firstIdentifier = $first->getInverseFunctionalIdentifier();
        $secondIdentifier = $second->getInverseFunctionalIdentifier();

        if (!$firstIdentifier instanceof InverseFunctionalIdentifier || !$secondIdentifier instanceof InverseFunctionalIdentifier) {
            // Groups without identifier
            return $first::class === $second::class
                && $firstIdentifier === $secondIdentifier
                && $first->getName() === $second->getName();
        }

        return $first::class === $second::class && $firstIdentifier->equals($secondIdentifier);
    }

    private function isSameObject(StatementObject $first, StatementObject $second): bool
    {
        return match (true) {
            $first instanceof Activity && $second instanceof Activity         => $first->getId()->equals($second->getId()),
            $first instanceof Actor && $second instanceof Actor               => $this->isSameActor($first, $second),
            $first instanceof SubStatement && $second instanceof SubStatement => $this->isSameActor($first->getActor(), $second->getActor())
                && $first->getVerb()->getId()->equals($second->getVerb()->getId())
                && $this->isSameObject($first->getObject(), $second->getObject()),
            default                                                           => $first->equals($second),
        };
    }

    private function isSameResult(?Result $first, ?Result $second): bool
    {
        return $first instanceof Result && $second instanceof Result ? $first->equals($second) : $first === $second;
    }

    private function isSameStatement(Statement $first, Statement $second): bool
    {
        return $this->isSameActor($first->getActor(), $second->getActor())
            && $first->getVerb()->getId()->equals($second->getVerb()->getId())
            && $this->isSameObject($first->getObject(), $second->getObject())
            && $this->isSameResult($first->getResult(), $second->getResult())
            && $first->getContext()?->getRegistration() === $second->getContext()?->getRegistration()
            // The repository can store the seconds only
            && $first->getCreated()?->getTimestamp() === $second->getCreated()?->getTimestamp()
            && $this->getAttachmentHashes($first) === $this->getAttachmentHashes($second);
    }
}
