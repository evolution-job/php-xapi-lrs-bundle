<?php

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\EventListener;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Xabbuh\XApi\Common\Exception\BadRequestException;
use Xabbuh\XApi\Common\Exception\ConflictException;
use Xabbuh\XApi\Common\Exception\NotFoundException;
use XApi\LrsBundle\App\XapiAttribute;
use XApi\LrsBundle\App\XapiHeader;
use XApi\LrsBundle\EventListener\ExceptionListener;
use XApi\LrsBundle\Service\RequestMatcher;

/**
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
class ExceptionListenerTest extends TestCase
{
    private BufferingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new BufferingLogger();
    }

    public function testAnUnexpectedExceptionIsLoggedAndItsMessageStaysPrivate(): void
    {
        $exception = new RuntimeException('Connection details');
        $event = $this->createExceptionEvent($exception);

        new ExceptionListener($this->logger, new RequestMatcher())->onKernelException($event);

        self::assertSame(500, $event->getResponse()?->getStatusCode());
        self::assertSame('Internal Server Error', $event->getResponse()?->getContent());

        $logs = $this->logger->cleanLogs();
        self::assertCount(1, $logs);
        self::assertSame('error', $logs[0][0]);
        self::assertSame($exception, $logs[0][2]['exception']);
        self::assertSame('xapi_lrs.statement.get', $logs[0][2]['route']);
    }

    public function testARefusedRequestIsNotLogged(): void
    {
        new ExceptionListener($this->logger, new RequestMatcher())->onKernelException($this->createExceptionEvent(new BadRequestException('Invalid request')));

        self::assertSame([], $this->logger->cleanLogs());
    }

    public function testPackageBadRequestExceptionBecomesABadRequestResponse(): void
    {
        $event = $this->createExceptionEvent(new BadRequestException('Invalid request'));

        new ExceptionListener($this->logger, new RequestMatcher())->onKernelException($event);

        self::assertSame(400, $event->getResponse()?->getStatusCode());
        self::assertSame('Invalid request', $event->getResponse()?->getContent());
        self::assertNotNull($event->getResponse()?->headers->get(XapiHeader::CONSISTENT_THROUGH_HEADER));
    }

    public function testPackageConflictExceptionBecomesAConflictResponse(): void
    {
        $event = $this->createExceptionEvent(new ConflictException('Statement conflict'));

        new ExceptionListener($this->logger, new RequestMatcher())->onKernelException($event);

        self::assertSame(409, $event->getResponse()?->getStatusCode());
        self::assertSame('Statement conflict', $event->getResponse()?->getContent());
        self::assertSame('1.0.3', $event->getResponse()?->headers->get(XapiHeader::VERSION));
    }

    public function testPackageNotFoundExceptionBecomesANotFoundResponse(): void
    {
        $event = $this->createExceptionEvent(new NotFoundException('Statement not found'));

        new ExceptionListener($this->logger, new RequestMatcher())->onKernelException($event);

        self::assertSame(404, $event->getResponse()?->getStatusCode());
        self::assertSame('Statement not found', $event->getResponse()?->getContent());
    }

    private function createExceptionEvent(\Throwable $throwable): ExceptionEvent
    {
        $request = new Request();
        $request->attributes->set(XapiAttribute::LRS_ROUTE, true);
        $request->attributes->set('_route', 'xapi_lrs.statement.get');

        return new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $throwable
        );
    }
}
