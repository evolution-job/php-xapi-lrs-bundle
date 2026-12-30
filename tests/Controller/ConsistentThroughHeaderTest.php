<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\Controller;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Xabbuh\XApi\Common\Exception\BadRequestException;
use XApi\LrsBundle\App\XapiAttribute;
use XApi\LrsBundle\App\XapiHeader;
use XApi\LrsBundle\EventListener\ExceptionListener;
use XApi\LrsBundle\Response\JsonResponse;
use XApi\LrsBundle\Response\StateDocumentResponse;
use XApi\LrsBundle\Service\RequestMatcher;

final class ConsistentThroughHeaderTest extends TestCase
{
    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Tokyo');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    public function testJsonResponseUsesUtc(): void
    {
        self::assertCurrentTimestamp(new JsonResponse([]));
    }

    public function testStateDocumentResponseUsesUtc(): void
    {
        self::assertCurrentTimestamp(new StateDocumentResponse('document'));
    }

    public function testErrorResponseUsesUtc(): void
    {
        $request = new Request(attributes: [XapiAttribute::LRS_ROUTE => true, '_route' => 'xapi_lrs.state.get']);
        $event = new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new BadRequestException('error')
        );

        new ExceptionListener(new NullLogger(), new RequestMatcher())->onKernelException($event);

        self::assertCurrentTimestamp($event->getResponse());
    }

    private static function assertCurrentTimestamp(?Response $response): void
    {
        $header = $response?->headers->get(XapiHeader::CONSISTENT_THROUGH_HEADER);

        self::assertNotNull($header);
        self::assertEqualsWithDelta(time(), new DateTimeImmutable($header)->getTimestamp(), 5);
    }
}
