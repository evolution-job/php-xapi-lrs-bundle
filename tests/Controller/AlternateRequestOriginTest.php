<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use XApi\LrsBundle\Tests\App\TestingKernel;

/**
 * The alternate request syntax is only accepted from the allowed origins.
 */
final class AlternateRequestOriginTest extends WebTestCase
{
    protected static function getKernelClass(): string
    {
        return TestingKernel::class;
    }

    #[DataProvider('provideOrigins')]
    public function testTheOriginIsChecked(?string $origin, int $status): void
    {
        $client = self::createClient();

        foreach (['PUT', 'DELETE'] as $method) {
            $client->request('POST', '/activities/state?method='.$method, [
                'activityId'               => 'https://example.org/activity',
                'agent'                    => '{"mbox":"mailto:agent@example.org"}',
                'content'                  => '{}',
                'Content-Type'             => 'application/json',
                'stateId'                  => 's',
                'X-Experience-API-Version' => '1.0.3',
            ], server: null === $origin ? [] : ['HTTP_ORIGIN' => $origin]);

            self::assertResponseStatusCodeSame($status);
        }
    }

    /**
     * @return iterable<string, array{?string, int}>
     */
    public static function provideOrigins(): iterable
    {
        yield 'allowed' => ['https://lrs.example.com', Response::HTTP_NO_CONTENT];
        yield 'same host' => ['http://localhost', Response::HTTP_NO_CONTENT];
        yield 'not a browser' => [null, Response::HTTP_NO_CONTENT];
        yield 'other website' => ['https://other.example.com', Response::HTTP_FORBIDDEN];
        yield 'opaque origin' => ['null', Response::HTTP_FORBIDDEN];
    }
}
