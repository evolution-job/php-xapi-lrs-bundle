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
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpFoundation\Response;
use XApi\LrsBundle\DependencyInjection\Configuration;
use XApi\LrsBundle\LaunchToken\LaunchTokenManager;
use XApi\LrsBundle\Tests\App\LaunchTokenKernel;

/**
 * @phpstan-type Call array{string, string, array<string, string>, string}
 */
final class LaunchTokenTest extends WebTestCase
{
    private const string ACTIVITY = 'https://example.org/activity';

    private const string AGENT = '456';

    private const string REGISTRATION = '123';

    private KernelBrowser $client;

    protected static function getKernelClass(): string
    {
        return LaunchTokenKernel::class;
    }

    protected function tearDown(): void
    {
        // The logger prints the logs that nobody read
        if (isset($this->client)) {
            $this->logs();
        }

        parent::tearDown();
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideRequests')]
    public function testAValidTokenGivesAccess(string $method, string $path, array $query, string $content): void
    {
        foreach (['report', 'enforce'] as $mode) {
            $this->start($mode);
            $this->send($method, $path, $query, $content, $this->token());

            self::assertNotContains($this->statusCode(), [Response::HTTP_UNAUTHORIZED, Response::HTTP_FORBIDDEN]);
            self::assertLessThan(500, $this->statusCode());
            self::assertSame([], $this->violations());
        }
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideRequests')]
    public function testNoTokenIsRefusedOrReported(string $method, string $path, array $query, string $content): void
    {
        $this->start('disabled');
        $this->send($method, $path, $query, $content);
        $expected = $this->statusCode();

        $this->start('report');
        $this->send($method, $path, $query, $content);
        self::assertSame($expected, $this->statusCode());
        self::assertSame(['missing'], $this->violations());

        $this->start('enforce');
        $this->send($method, $path, $query, $content);
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->statusCode());
        self::assertSame('1.0.3', $this->client->getResponse()->headers->get('X-Experience-API-Version'));
    }

    /**
     * @return iterable<string, Call>
     */
    public static function provideRequests(): iterable
    {
        yield from self::provideRequestsOfARegistration();

        foreach (self::provideRequestsOfAnAgent() as $name => $request) {
            yield $name => $request;
        }

        yield 'activity' => ['GET', '/activities', ['activityId' => self::ACTIVITY], ''];
        yield 'activity profile' => ['PUT', '/activities/profile', ['activityId' => self::ACTIVITY, 'profileId' => 'p'], '{}'];
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideRequestsOfARegistration')]
    public function testTheTokenIsLimitedToItsRegistration(string $method, string $path, array $query, string $content): void
    {
        $this->assertViolation('registration mismatch', Response::HTTP_FORBIDDEN, [$method, $path, $query, $content], $this->token('124'));
    }

    /**
     * @return iterable<string, Call>
     */
    public static function provideRequestsOfARegistration(): iterable
    {
        yield 'statement' => ['POST', '/statements', [], self::statement()];
        yield 'statements' => ['POST', '/statements', [], sprintf('[%s]', self::statement())];
        yield 'statement with an id' => ['PUT', '/statements', ['statementId' => '39e24cc4-69af-4b01-a824-1fdc6ea8a3af'], self::statement()];
        yield 'statement list' => ['GET', '/statements', ['registration' => self::REGISTRATION], ''];
        yield 'state' => ['PUT', '/activities/state', self::state(), '{}'];
        yield 'state read' => ['GET', '/activities/state', self::state(), ''];
        yield 'state deletion' => ['DELETE', '/activities/state', self::state(), ''];
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideRequestsOfAnAgent')]
    public function testTheTokenIsLimitedToItsAgent(string $method, string $path, array $query, string $content): void
    {
        $this->assertViolation('agent mismatch', Response::HTTP_FORBIDDEN, [$method, $path, $query, $content], $this->token(agentName: '457'));
    }

    /**
     * @return iterable<string, Call>
     */
    public static function provideRequestsOfAnAgent(): iterable
    {
        yield 'agent' => ['GET', '/agents', ['agent' => self::agent()], ''];
        yield 'agent profile' => ['PUT', '/agents/profile', ['agent' => self::agent(), 'profileId' => 'p'], '{}'];
        yield 'state of an agent' => ['PUT', '/activities/state', self::state(), '{}'];
        yield 'statement of an agent' => ['POST', '/statements', [], self::statement()];
        yield 'statement list of an agent' => ['GET', '/statements', ['registration' => self::REGISTRATION, 'agent' => self::agent()], ''];
    }

    public function testEveryStatementOfABatchIsChecked(): void
    {
        $batch = sprintf('[%s,%s]', self::statement(), self::statement('124'));

        $this->assertViolation('registration mismatch', Response::HTTP_FORBIDDEN, ['POST', '/statements', [], $batch], $this->token());
    }

    public function testAStatementListWithoutRegistrationIsNotCovered(): void
    {
        $this->assertViolation('registration mismatch', Response::HTTP_FORBIDDEN, ['GET', '/statements', [], ''], $this->token());
    }

    public function testExpiredAndOtherTokensAreNotValid(): void
    {
        $request = ['PUT', '/activities/state', self::state(), '{}'];

        $this->assertViolation('invalid', Response::HTTP_UNAUTHORIZED, $request, 'a-static-token');
        $this->assertViolation('expired', Response::HTTP_UNAUTHORIZED, $request, $this->token(now: '-13 hours'));
    }

    public function testTheAlternateRequestSyntaxIsChecked(): void
    {
        $this->start('enforce');
        $parameters = [...self::state(), 'X-Experience-API-Version' => '1.0.3', 'Content-Type' => 'application/json', 'content' => '{}'];

        $this->client->request('POST', '/activities/state?method=PUT', $parameters);
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->statusCode());

        $this->client->request('POST', '/activities/state?method=PUT', [...$parameters, 'Authorization' => $this->token()]);
        self::assertSame(Response::HTTP_NO_CONTENT, $this->statusCode());

        $this->client->request('POST', '/activities/state?method=PUT', [...$parameters, 'Authorization' => $this->token('124')]);
        self::assertSame(Response::HTTP_FORBIDDEN, $this->statusCode());
    }

    public function testAboutAndPreflightRequestsStayPublic(): void
    {
        $this->start('enforce');

        $this->send('GET', '/about');
        self::assertSame(Response::HTTP_OK, $this->statusCode());

        $this->client->request('OPTIONS', '/statements', server: ['HTTP_ORIGIN' => 'https://lrs.example.com']);
        self::assertLessThan(300, $this->statusCode());
        self::assertSame([], $this->violations());
    }

    public function testARefusalCanBeReadFromTheAllowedOrigins(): void
    {
        $this->start('enforce');
        $this->client->request('GET', '/activities/state', self::state(), server: ['HTTP_ORIGIN' => 'https://lrs.example.com', 'HTTP_X_EXPERIENCE_API_VERSION' => '1.0.3']);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->statusCode());
        self::assertSame('https://lrs.example.com', $this->client->getResponse()->headers->get('Access-Control-Allow-Origin'));
    }

    public function testTheTokenIsNotLogged(): void
    {
        $token = $this->token('124');
        $this->start('report');
        $this->send('PUT', '/activities/state', self::state(), '{}', $token);

        $logs = json_encode($this->logs(), JSON_THROW_ON_ERROR);
        self::assertStringContainsString('registration mismatch', $logs);
        self::assertStringNotContainsString(substr($token, 6, 20), $logs);
    }

    public function testTheConfigurationIsDisabledByDefault(): void
    {
        $config = new Processor()->processConfiguration(new Configuration(), [['type' => 'in_memory']]);

        self::assertSame(['mode' => 'disabled', 'lifetime' => 43200, 'secret' => '%kernel.secret%'], $config['launch_token']);
    }

    public function testAnUnknownModeIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new Processor()->processConfiguration(new Configuration(), [['type' => 'in_memory', 'launch_token' => ['mode' => 'on']]]);
    }

    private static function agent(): string
    {
        return sprintf('{"objectType":"Agent","account":{"homePage":"https://example.org","name":"%s"}}', self::AGENT);
    }

    /**
     * @param Call $request
     */
    private function assertViolation(string $violation, int $status, array $request, string $token): void
    {
        $this->start('enforce');
        $this->send(...[...$request, $token]);
        self::assertSame($status, $this->statusCode());
        self::assertSame([$violation], $this->violations());

        $this->start('report');
        $this->send(...[...$request, $token]);
        self::assertNotSame($status, $this->statusCode());
        self::assertSame([$violation], $this->violations());
    }

    /**
     * @return list<array{string, string, array<string, mixed>}>
     */
    private function logs(): array
    {
        /** @var BufferingLogger $logger */
        $logger = $this->client->getContainer()->get('logger');

        return array_values(array_filter(
            $logger->cleanLogs(),
            static fn (array $log): bool => str_starts_with((string) $log[1], 'xAPI launch token')
        ));
    }

    /**
     * @param array<string, string> $query
     */
    private function send(string $method, string $path, array $query = [], string $content = '', ?string $token = null): void
    {
        $this->client->request($method, $path.'?'.http_build_query($query), server: array_filter([
            'CONTENT_TYPE'                  => 'application/json',
            'HTTP_AUTHORIZATION'            => $token,
            'HTTP_X_EXPERIENCE_API_VERSION' => '1.0.3',
        ]), content: $content);
    }

    private function start(string $mode): void
    {
        if (isset($this->client)) {
            $this->logs();
        }

        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => $mode, 'debug' => true]);
        $this->client->disableReboot();
    }

    /**
     * @return array<string, string>
     */
    private static function state(): array
    {
        return [
            'activityId'   => self::ACTIVITY,
            'agent'        => self::agent(),
            'registration' => self::REGISTRATION,
            'stateId'      => 's',
        ];
    }

    private static function statement(string $registration = self::REGISTRATION): string
    {
        return sprintf(
            '{"actor":%s,"verb":{"id":"http://adlnet.gov/expapi/verbs/passed"},"object":{"id":"%s"},"context":{"registration":"%s"}}',
            self::agent(),
            self::ACTIVITY,
            $registration
        );
    }

    private function statusCode(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function token(string $registration = self::REGISTRATION, string $agentName = self::AGENT, string $now = 'now'): string
    {
        // Same secret as TestingKernel
        return new LaunchTokenManager('F00', 43200)->create($registration, $agentName, new DateTimeImmutable($now));
    }

    /**
     * @return string[]
     */
    private function violations(): array
    {
        return array_map(static fn (array $log): string => $log[2]['violation'], $this->logs());
    }
}
