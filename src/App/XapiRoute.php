<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\App;

use Symfony\Component\HttpFoundation\Request;

/**
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final class XapiRoute
{
    public const string STATEMENT_GET = 'xapi_lrs.statement.get';

    private const string PREFIX = 'xapi_lrs.';

    /**
     * Name of the route in the bundle, without the "name_prefix" that an application can add when it imports the routes.
     */
    public static function name(Request $request): string
    {
        $route = (string) $request->attributes->get('_route');
        $position = strrpos($route, self::PREFIX);

        return false === $position ? $route : substr($route, $position);
    }
}
