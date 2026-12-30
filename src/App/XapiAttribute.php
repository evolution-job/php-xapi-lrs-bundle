<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\App;

/**
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final class XapiAttribute
{
    /** Files sent with the alternate request syntax: ['<SHA-256 hash>' => ['content' => '<content>']] */
    public const string ATTACHMENTS = '_xapi_lrs_attachments';

    public const string LRS_ROUTE = 'xapi_lrs.route';
}