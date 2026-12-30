<?php

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Service;

use Symfony\Component\HttpKernel\Event\KernelEvent;
use XApi\LrsBundle\App\XapiAttribute;

/**
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final class RequestMatcher
{
    public function matches(KernelEvent $kernelEvent): bool
    {
        if (!$kernelEvent->isMainRequest()) {
            return false;
        }

        // Not the name of the route: an application can add a prefix to it
        return $kernelEvent->getRequest()->attributes->has(XapiAttribute::LRS_ROUTE);
    }
}