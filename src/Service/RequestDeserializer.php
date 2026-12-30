<?php

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Service;

use JsonException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\Exception\InvalidArgumentException;
use Xabbuh\XApi\Common\Exception\BadRequestException;
use Xabbuh\XApi\Common\Exception\UnsupportedStatementVersionException;
use Xabbuh\XApi\Model\State;
use Xabbuh\XApi\Model\Statement;
use Xabbuh\XApi\Model\SubStatement;
use Xabbuh\XApi\Serializer\Exception\DeserializationException;
use Xabbuh\XApi\Serializer\StatementSerializerInterface;
use Xabbuh\XApi\Serializer\StateSerializerInterface;
use XApi\LrsBundle\App\XapiAttribute;

/**
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final readonly class RequestDeserializer
{
    public function __construct(
        private StatementSerializerInterface $statementSerializer,
        private StateSerializerInterface $stateSerializer,
        private MultipartStatementParser $multipartStatementParser
    ) { }

    /**
     * @throws BadRequestException
     */
    public function deserializeState(Request $request): State
    {
        $this->validateStateQueryParameters($request);

        try {
            $parameters = [];
            foreach ($request->query->all() as $key => $value) {
                if (is_string($value) && str_starts_with($value, '{') && str_ends_with($value, '}')) {
                    $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
                }

                $parameters[$key] = $value;
            }

            $state = $this->stateSerializer->deserializeState(
                json_encode($parameters, JSON_THROW_ON_ERROR),
                $request->getContent() ?? ''
            );

            if (in_array($request->getMethod(), [Request::METHOD_POST, Request::METHOD_PUT], true)) {
                $contentType = $this->getContentType($request);

                if ('application/json' !== $this->getMediaType($contentType)) {
                    $state = new State(
                        $state->getActivity(),
                        $state->getAgent(),
                        $state->getStateId(),
                        $state->getRegistrationId(),
                        $request->getContent(),
                        $contentType
                    );
                } else {
                    $state = $state->withContentType($contentType);
                }
            }

            if (
                null === $state->getStateId()
                && in_array($request->getMethod(), [Request::METHOD_POST, Request::METHOD_PUT], true)
            ) {
                throw new BadRequestException('The stateId parameter is required for this request.');
            }

            return $state;
        } catch (InvalidArgumentException|DeserializationException|JsonException) {
            throw $this->createBadRequestException('state');
        }
    }

    /**
     * @return Statement|Statement[]
     * @throws BadRequestException
     */
    public function deserializeStatement(Request $request): Statement|array
    {
        try {
            $content = $request->getContent() ?? '';
            $attachments = $request->attributes->get(XapiAttribute::ATTACHMENTS) ?? [];

            if ($this->isMultipartRequest($request)) {
                [$content, $attachments] = $this->multipartStatementParser->parse(
                    $content,
                    $request->headers->get('Content-Type')
                );
            }

            if (str_starts_with(ltrim($content), '[')) {
                $statements = $this->statementSerializer->deserializeStatements($content, $attachments);
                array_walk($statements, $this->validateAttachments(...));

                return $statements;
            }

            $statement = $this->statementSerializer->deserializeStatement($content, $attachments);
            $this->validateAttachments($statement);

            return $statement;
        } catch (UnsupportedStatementVersionException|InvalidArgumentException|DeserializationException) {
            throw $this->createBadRequestException('statement');
        }
    }

    private function createBadRequestException(string $type): BadRequestException
    {
        return new BadRequestException(
            sprintf('The content of the request cannot be deserialized into a valid xAPI %s.', $type)
        );
    }

    private function getContentType(Request $request): ?string
    {
        $contentType = $request->headers->get('Content-Type');

        return null === $contentType ? null : trim($contentType);
    }

    private function getMediaType(?string $contentType): string
    {
        return strtolower(trim(explode(';', $contentType ?? '', 2)[0]));
    }

    private function isMultipartRequest(Request $request): bool
    {
        $contentType = $this->getContentType($request);
        if (null === $contentType) {
            return false;
        }

        $mediaType = $this->getMediaType($contentType);
        if (!str_starts_with($mediaType, 'multipart/')) {
            return false;
        }

        if ('multipart/mixed' !== $mediaType) {
            throw new BadRequestException('Statement attachment uploads must use multipart/mixed.');
        }

        return preg_match('/(?:^|;)\s*boundary\s*=/i', $contentType) === 1;
    }

    /**
     * These values become headers when the attachments are read.
     *
     * @throws BadRequestException
     */
    private function validateAttachments(Statement $statement): void
    {
        $object = $statement->getObject();
        $attachments = [
            ...($statement->getAttachments() ?? []),
            ...($object instanceof SubStatement ? $object->getAttachments() ?? [] : []),
        ];

        foreach ($attachments as $attachment) {
            if (1 === preg_match('/[[:cntrl:]]/', $attachment->getContentType().$attachment->getSha2())) {
                throw new BadRequestException('The contentType and sha2 of an attachment must not contain control characters.');
            }
        }
    }

    /**
     * @throws BadRequestException
     */
    private function validateStateQueryParameters(Request $request): void
    {
        $allowedParameters = match ($request->getMethod()) {
            Request::METHOD_GET, Request::METHOD_HEAD => ['activityId', 'agent', 'registration', 'stateId', 'since'],
            Request::METHOD_POST, Request::METHOD_PUT, Request::METHOD_DELETE => ['activityId', 'agent', 'registration', 'stateId'],
            default => [],
        };

        $unknownParameters = array_diff(array_keys($request->query->all()), $allowedParameters);
        if ([] !== $unknownParameters) {
            throw new BadRequestException(sprintf(
                'Unrecognized query parameter(s): "%s".',
                implode('", "', $unknownParameters)
            ));
        }

        if (
            $request->query->has('since')
            && $request->query->has('stateId')
        ) {
            throw new BadRequestException('The "since" parameter cannot be used with "stateId".');
        }
    }
}
