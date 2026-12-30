<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\Tests\LaunchToken;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use XApi\LrsBundle\LaunchToken\LaunchToken;
use XApi\LrsBundle\LaunchToken\LaunchTokenManager;
use XApi\LrsBundle\LaunchToken\LaunchTokenViolation;

final class LaunchTokenManagerTest extends TestCase
{
    private const string NOW = '2027-01-01 12:00:00 UTC';

    private LaunchTokenManager $launchTokenManager;

    protected function setUp(): void
    {
        $this->launchTokenManager = new LaunchTokenManager('secret', 3600);
    }

    #[DataProvider('provideNames')]
    public function testTheTokenGivesBackItsAgentAndRegistration(string $registration, string $agentName): void
    {
        $token = $this->read($this->create($registration, $agentName));

        self::assertInstanceOf(LaunchToken::class, $token);
        self::assertSame($registration, $token->registration);
        self::assertSame($agentName, $token->agentName);
        self::assertNull($token->agentHomePage);
        self::assertSame('2027-01-01 13:00:00', $token->expiresAt->format('Y-m-d H:i:s'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideNames(): iterable
    {
        yield 'numbers' => ['123', '456'];
        yield 'uuid and email' => ['0190b0a6-7d0c-7f4e-8d5b-5c1f3f2f9a10', 'a.b@example.org'];
        yield 'other characters' => ['a.b-c', 'é: ~/+=?'];
    }

    public function testTheTokenGivesBackTheHomePageOfItsAgent(): void
    {
        $token = $this->read($this->create('123', '456', 'https://example.org:8443/é'));

        self::assertInstanceOf(LaunchToken::class, $token);
        self::assertSame('123', $token->registration);
        self::assertSame('456', $token->agentName);
        self::assertSame('https://example.org:8443/é', $token->agentHomePage);
    }

    public function testTheHomePageCannotBeChangedRemovedOrAdded(): void
    {
        $credentials = (string) base64_decode(substr($this->create('123', '456', 'https://example.org'), 6));
        [$start, $agentName, $homePage, $signature] = explode('.', $credentials);
        [, , $otherSignature] = explode('.', (string) base64_decode(substr($this->create('123', '456'), 6)));

        $changed = [
            'changed' => [$start, $agentName, 'aHR0cHM6Ly9vdGhlci5vcmc', $signature],
            'removed' => [$start, $agentName, $signature],
            'added'   => [$start, $agentName, $homePage, $otherSignature],
        ];

        foreach ($changed as $change => $parts) {
            self::assertSame(LaunchTokenViolation::Invalid, $this->read('Basic '.base64_encode(implode('.', $parts))), $change);
        }
    }

    public function testTheTokenIsAnHttpBasicHeader(): void
    {
        self::assertMatchesRegularExpression('~^Basic [A-Za-z0-9+/]+=*$~D', $this->create('123', '456'));
    }

    public function testTheTokenExpires(): void
    {
        $token = $this->create('123', '456');

        self::assertInstanceOf(LaunchToken::class, $this->read($token, '+3599 seconds'));
        self::assertSame(LaunchTokenViolation::Expired, $this->read($token, '+3600 seconds'));
    }

    public function testTheExpirationOfTheTokensAlreadyCreatedIsKnown(): void
    {
        $expiration = $this->launchTokenManager->getExpiration(new DateTimeImmutable(self::NOW));
        $token = $this->read($this->create('123', '456'));
        $nextToken = $this->launchTokenManager->read(
            $this->launchTokenManager->create('123', '456', new DateTimeImmutable(self::NOW)->modify('+1 second')),
            new DateTimeImmutable(self::NOW)
        );

        self::assertInstanceOf(LaunchToken::class, $token);
        self::assertInstanceOf(LaunchToken::class, $nextToken);
        self::assertEquals($expiration, $token->expiresAt);
        self::assertGreaterThan($expiration, $nextToken->expiresAt);
    }

    public function testNoHeaderIsAMissingToken(): void
    {
        self::assertSame(LaunchTokenViolation::Missing, $this->read(null));
        self::assertSame(LaunchTokenViolation::Missing, $this->read(' '));
    }

    #[DataProvider('provideInvalidHeaders')]
    public function testOtherHeadersAreInvalid(string $authorization): void
    {
        self::assertSame(LaunchTokenViolation::Invalid, $this->read($authorization));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidHeaders(): iterable
    {
        yield 'free text' => ['a-static-token'];
        yield 'bearer' => ['Bearer abc'];
        yield 'not base64' => ['Basic !!!'];
        yield 'user and password' => ['Basic '.base64_encode('user:password')];
        yield 'empty signature' => ['Basic '.base64_encode('123:1798804800.NDU2.')];
    }

    public function testNoPartOfTheTokenCanBeChanged(): void
    {
        $credentials = (string) base64_decode(substr($this->create('123', '456'), 6));
        [$registration, $rest] = explode(':', $credentials);
        [$expiration, $agentName, $signature] = explode('.', $rest);

        $changed = [
            'registration' => ['124', $expiration, $agentName, $signature],
            'expiration'   => [$registration, (string) ((int) $expiration + 1), $agentName, $signature],
            'agent'        => [$registration, $expiration, 'NDU3', $signature],
            'signature'    => [$registration, $expiration, $agentName, strrev($signature)],
        ];

        foreach ($changed as $part => $values) {
            $authorization = 'Basic '.base64_encode(vsprintf('%s:%s.%s.%s', $values));

            self::assertSame(LaunchTokenViolation::Invalid, $this->read($authorization), $part);
        }
    }

    public function testATokenSignedWithAnotherSecretIsInvalid(): void
    {
        $token = new LaunchTokenManager('other', 3600)->create('123', '456', new DateTimeImmutable(self::NOW));

        self::assertSame(LaunchTokenViolation::Invalid, $this->read($token));
    }

    #[DataProvider('provideInvalidArguments')]
    public function testTheArgumentsAreChecked(string $registration, string $agentName, ?string $agentHomePage = null): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->create($registration, $agentName, $agentHomePage);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: string}>
     */
    public static function provideInvalidArguments(): iterable
    {
        yield 'no registration' => ['', '456'];
        yield 'colon in the registration' => ['1:23', '456'];
        yield 'no agent' => ['123', ''];
        yield 'empty home page' => ['123', '456', ''];
    }

    public function testTheSecretIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LaunchTokenManager('', 3600);
    }

    private function create(string $registration, string $agentName, ?string $agentHomePage = null): string
    {
        return $this->launchTokenManager->create($registration, $agentName, new DateTimeImmutable(self::NOW), $agentHomePage);
    }

    private function read(?string $authorization, string $delay = '+0 second'): LaunchToken|LaunchTokenViolation
    {
        return $this->launchTokenManager->read($authorization, new DateTimeImmutable(self::NOW)->modify($delay));
    }
}
