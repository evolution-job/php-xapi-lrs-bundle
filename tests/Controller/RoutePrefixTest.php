<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use XApi\LrsBundle\LaunchToken\LaunchTokenManager;
use XApi\LrsBundle\Service\StatementContinuationManager;
use XApi\LrsBundle\Tests\App\RoutePrefixKernel;

/**
 * The checks don't depend on the names given to the routes by the application.
 */
final class RoutePrefixTest extends WebTestCase
{
    private const string AGENT = '{"objectType":"Agent","account":{"homePage":"https://example.org","name":"456"}}';

    private KernelBrowser $client;

    protected static function getKernelClass(): string
    {
        return RoutePrefixKernel::class;
    }

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    public function testTheLaunchTokenIsRequired(): void
    {
        $this->send('GET', '/activities', ['activityId' => 'https://example.org/activity']);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertResponseHeaderSame('X-Experience-API-Version', '1.0.3');

        $this->send('GET', '/about');
        self::assertResponseIsSuccessful();
    }

    public function testTheLaunchTokenIsLimitedToItsAgentAndRegistration(): void
    {
        $this->send('GET', '/agents', ['agent' => self::AGENT], $this->token());
        self::assertResponseIsSuccessful();

        $this->send('GET', '/statements', ['registration' => '124'], $this->token());
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->send('GET', '/agents', ['agent' => self::AGENT], $this->token('457'));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testTheContentTypeOfTheDocumentsIsChecked(): void
    {
        $this->send('PUT', '/agents/profile', ['agent' => self::AGENT, 'profileId' => 'p'], $this->token(), 'text/html');
        self::assertResponseStatusCodeSame(Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
    }

    public function testTheNextPageUsesTheRouteOfTheApplication(): void
    {
        /** @var StatementContinuationManager $statementContinuationManager */
        $statementContinuationManager = self::getContainer()->get(StatementContinuationManager::class);

        self::assertStringStartsWith('/lrs/statements?moreId=', $statementContinuationManager->createMoreUrl([], 1, 0, 'app_xapi_lrs.statement.get')->getValue());
    }

    /**
     * @param array<string, string> $query
     */
    private function send(string $method, string $path, array $query = [], ?string $token = null, string $contentType = 'application/json'): void
    {
        $this->client->request($method, '/lrs'.$path.'?'.http_build_query($query), server: array_filter([
            'CONTENT_TYPE'                  => $contentType,
            'HTTP_AUTHORIZATION'            => $token,
            'HTTP_X_EXPERIENCE_API_VERSION' => '1.0.3',
        ]), content: '{}');
    }

    private function token(string $agentName = '456'): string
    {
        // Same secret as TestingKernel
        return new LaunchTokenManager('F00', 43200)->create('123', $agentName);
    }
}
