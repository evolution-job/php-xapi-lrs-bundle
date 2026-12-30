<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\EventListener;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use XApi\LrsBundle\App\XapiRoute;
use XApi\LrsBundle\LaunchToken\LaunchToken;
use XApi\LrsBundle\LaunchToken\LaunchTokenManager;
use XApi\LrsBundle\LaunchToken\LaunchTokenMode;
use XApi\LrsBundle\LaunchToken\LaunchTokenRevocationCheckerInterface;
use XApi\LrsBundle\LaunchToken\LaunchTokenScopeChecker;
use XApi\LrsBundle\LaunchToken\LaunchTokenViolation;
use XApi\LrsBundle\Service\RequestMatcher;

/**
 * Checks the launch token of the requests: first the token itself, then its agent and registration,
 * once the SerializerListener has read the content.
 *
 * The About resource stays public, as the xAPI specification asks.
 *
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'authenticate', priority: 5)]
#[AsEventListener(event: KernelEvents::REQUEST, method: 'authorize', priority: -3)]
final readonly class LaunchTokenListener
{
    private const string ATTRIBUTE = '_xapi_lrs_launch_token';

    public function __construct(
        private LaunchTokenManager $launchTokenManager,
        private LaunchTokenMode $launchTokenMode,
        private LaunchTokenScopeChecker $launchTokenScopeChecker,
        private LoggerInterface $logger,
        private RequestMatcher $requestMatcher,
        private ?LaunchTokenRevocationCheckerInterface $launchTokenRevocationChecker = null
    ) { }

    public function authenticate(RequestEvent $requestEvent): void
    {
        if (!$this->isProtected($requestEvent)) {
            return;
        }

        $request = $requestEvent->getRequest();
        $result = $this->launchTokenManager->read($request->headers->get('Authorization'));

        if ($result instanceof LaunchToken && true === $this->launchTokenRevocationChecker?->isRevoked($result)) {
            $result = LaunchTokenViolation::Revoked;
        }

        if ($result instanceof LaunchTokenViolation && LaunchTokenMode::Enforce === $this->launchTokenMode) {
            $this->refuse($request, $result);
        }

        $request->attributes->set(self::ATTRIBUTE, $result);
    }

    public function authorize(RequestEvent $requestEvent): void
    {
        if (!$this->isProtected($requestEvent)) {
            return;
        }

        $request = $requestEvent->getRequest();
        $result = $request->attributes->get(self::ATTRIBUTE);

        $violation = $result instanceof LaunchToken
            ? $this->launchTokenScopeChecker->check($result, $request)
            : $result;

        if (!$violation instanceof LaunchTokenViolation) {
            return;
        }

        if (LaunchTokenMode::Enforce === $this->launchTokenMode) {
            $this->refuse($request, $violation);
        }

        $this->log($request, $violation);
    }

    private function isProtected(RequestEvent $requestEvent): bool
    {
        $request = $requestEvent->getRequest();

        return $this->requestMatcher->matches($requestEvent)
            && !$request->isMethod(Request::METHOD_OPTIONS)
            && 'xapi_lrs.about.get' !== XapiRoute::name($request);
    }

    private function log(Request $request, LaunchTokenViolation $launchTokenViolation): void
    {
        $registration = $this->launchTokenScopeChecker->findRegistration($request);

        // The token itself is never logged
        $this->logger->warning(
            sprintf('xAPI launch token: %s (registration: %s)', $launchTokenViolation->value, $registration ?? 'none'),
            [
                'method'       => $request->getMethod(),
                'mode'         => $this->launchTokenMode->value,
                'registration' => $registration,
                'route'        => $request->attributes->get('_route'),
                'violation'    => $launchTokenViolation->value,
            ]
        );
    }

    private function refuse(Request $request, LaunchTokenViolation $launchTokenViolation): never
    {
        $this->log($request, $launchTokenViolation);

        throw new HttpException(
            $launchTokenViolation->getStatusCode(),
            sprintf('The launch token does not give access to this resource: %s.', $launchTokenViolation->value)
        );
    }
}
