<?php

declare(strict_types=1);

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\LrsBundle\LaunchToken;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Creates and reads the value of the "auth" launch parameter, which the activity sends back
 * in the Authorization header.
 *
 * It uses the HTTP Basic format, that every xAPI client supports:
 *
 *     Basic base64(<registration>:<expiration>.<agent name>.<signature>)
 *
 * The value is signed, not stored: it can't be revoked before its expiration.
 *
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final readonly class LaunchTokenManager
{
    private const string ALGORITHM = 'sha256';

    /** Keeps the signature apart from the other uses of the same secret */
    private const string PURPOSE = 'xapi_lrs.launch_token';

    private const string SCHEME = 'Basic';

    public function __construct(
        private string $secret,
        private int $lifetime
    ) {
        if ('' === $secret) {
            throw new InvalidArgumentException('The launch tokens need a secret.');
        }
    }

    /**
     * The value has to be encoded (RFC 3986) before it is added to a URL.
     *
     * @param string $agentName name of the account that identifies the agent
     */
    public function create(string $registration, string $agentName, ?DateTimeImmutable $now = null): string
    {
        // RFC 7617: the user part of the credentials can't contain a colon
        if ('' === $registration || str_contains($registration, ':')) {
            throw new InvalidArgumentException('The registration must not be empty, nor contain a colon.');
        }

        if ('' === $agentName) {
            throw new InvalidArgumentException('The agent name must not be empty.');
        }

        $expiration = ($now ?? new DateTimeImmutable())->getTimestamp() + $this->lifetime;

        return sprintf('%s %s', self::SCHEME, base64_encode(sprintf('%s:%d.%s.%s',
            $registration,
            $expiration,
            $this->encode($agentName),
            $this->sign($registration, $expiration, $agentName)
        )));
    }

    /**
     * @return LaunchToken|LaunchTokenViolation the token, or why it can't be used
     */
    public function read(?string $authorization, ?DateTimeImmutable $now = null): LaunchToken|LaunchTokenViolation
    {
        $authorization = trim($authorization ?? '');

        if ('' === $authorization) {
            return LaunchTokenViolation::Missing;
        }

        if (1 !== preg_match('~^'.self::SCHEME.' +([a-z0-9+/]+=*)$~iD', $authorization, $header)) {
            return LaunchTokenViolation::Invalid;
        }

        $credentials = base64_decode($header[1], true);

        if (
            false === $credentials
            || 1 !== preg_match('~^([^:]+):(\d{1,12})\.([\w-]+)\.([\w-]+)$~D', $credentials, $parts)
        ) {
            return LaunchTokenViolation::Invalid;
        }

        [, $registration, $expiration, $encodedAgentName, $signature] = $parts;
        $agentName = $this->decode($encodedAgentName);
        $expiration = (int) $expiration;

        if (!hash_equals($this->sign($registration, $expiration, $agentName), $signature)) {
            return LaunchTokenViolation::Invalid;
        }

        if ($expiration <= ($now ?? new DateTimeImmutable())->getTimestamp()) {
            return LaunchTokenViolation::Expired;
        }

        return new LaunchToken($registration, $agentName, new DateTimeImmutable('@'.$expiration));
    }

    private function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'));
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function sign(string $registration, int $expiration, string $agentName): string
    {
        // Encoded parts: two different tokens never give the same signed text
        $text = implode('.', [self::PURPOSE, $this->encode($registration), $expiration, $this->encode($agentName)]);

        return $this->encode(hash_hmac(self::ALGORITHM, $text, $this->secret, true));
    }
}
