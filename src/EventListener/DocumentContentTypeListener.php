<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use XApi\LrsBundle\App\XapiRoute;
use XApi\LrsBundle\Response\MultipartResponse;
use XApi\LrsBundle\Response\StateDocumentResponse;
use XApi\LrsBundle\Service\DocumentContentTypeChecker;
use XApi\LrsBundle\Service\RequestMatcher;

/**
 * Applies the allowed content types to State and Profile documents.
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', priority: 0)]
#[AsEventListener(event: KernelEvents::RESPONSE, method: 'onKernelResponse')]
final readonly class DocumentContentTypeListener
{
    private const array DOCUMENT_ROUTE_PREFIXES = [
        'xapi_lrs.activity.profile.',
        'xapi_lrs.agent.profile.',
        'xapi_lrs.state.',
    ];

    private const string FALLBACK_CONTENT_TYPE = 'application/octet-stream';

    public function __construct(
        private DocumentContentTypeChecker $documentContentTypeChecker,
        private RequestMatcher $requestMatcher
    ) { }

    /**
     * Must be executed after AlternateRequestSyntaxListener and the Symfony Routing Listener.
     */
    public function onKernelRequest(RequestEvent $requestEvent): void
    {
        if (!$this->requestMatcher->matches($requestEvent)) {
            return;
        }

        $request = $requestEvent->getRequest();

        if (!in_array($request->getMethod(), [Request::METHOD_POST, Request::METHOD_PUT], true) || !$this->isDocumentRoute($request)) {
            return;
        }

        $contentType = trim($request->headers->get('Content-Type') ?? '');

        if ('' === $contentType || $this->documentContentTypeChecker->isAllowed($contentType)) {
            return;
        }

        throw new UnsupportedMediaTypeHttpException('This content type is not allowed for xAPI documents.');
    }

    public function onKernelResponse(ResponseEvent $responseEvent): void
    {
        $response = $responseEvent->getResponse();

        if (!$response instanceof StateDocumentResponse && !$response instanceof MultipartResponse) {
            return;
        }

        if ($response instanceof StateDocumentResponse && !$this->documentContentTypeChecker->isAllowed($response->headers->get('Content-Type'))) {
            $response->headers->set('Content-Type', self::FALLBACK_CONTENT_TYPE);
        }

        $response->headers->set('Content-Disposition', HeaderUtils::DISPOSITION_ATTACHMENT);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
    }

    private function isDocumentRoute(Request $request): bool
    {
        $route = XapiRoute::name($request);

        return array_any(
            self::DOCUMENT_ROUTE_PREFIXES,
            static fn (string $prefix): bool => str_starts_with($route, $prefix)
        );
    }
}
