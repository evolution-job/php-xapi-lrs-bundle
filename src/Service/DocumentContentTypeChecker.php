<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Service;

/**
 * Checks the content type of State and Profile documents.
 */
final readonly class DocumentContentTypeChecker
{
    public const array DEFAULT_CONTENT_TYPES = [
        'application/json',
        'application/octet-stream',
        'application/x-www-form-urlencoded',
        'text/plain',
    ];

    /**
     * A single media type with optional parameters.
     */
    private const string PATTERN = '~^([a-z0-9.+-]+/[a-z0-9.+-]+)(?:\s*;\s*[a-z0-9_-]+=(?:[a-z0-9_.:/+-]+|"[a-z0-9_.:/+ -]*"))*\s*;?$~iD';

    /**
     * @param string[] $allowedContentTypes Media types in lower case, without parameters
     */
    public function __construct(private array $allowedContentTypes = self::DEFAULT_CONTENT_TYPES) { }

    public function isAllowed(?string $contentType): bool
    {
        return 1 === preg_match(self::PATTERN, trim($contentType ?? ''), $matches)
            && in_array(strtolower($matches[1]), $this->allowedContentTypes, true);
    }
}
