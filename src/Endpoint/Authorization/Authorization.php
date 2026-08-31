<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Endpoint\Authorization;

use Fairway\CavokApi\CavokClient;
use Fairway\CavokApi\Exception\InvalidResponseException;
use Fairway\CavokApi\Exception\NotAuthorizedException;
use GuzzleHttp\RequestOptions;
use kornrunner\Keccak;
use Throwable;

/**
 * Session login.
 *
 * The password encoding is not fixed: GET /passwordInfo reports what the
 * instance expects, so we ask first — hardcoding md5 fails elsewhere as a
 * plain "login incorrect".
 */
final class Authorization
{
    private const PATH = 'session';
    private const PATH_PASSWORD_INFO = 'passwordInfo';

    public const METHOD_PLAIN = 'CRYPTNONE';
    public const METHOD_MD5 = 'CRYPTMD5';
    public const METHOD_SHA3 = 'CRYPTSHA3';

    /** @var array{passwordMethod: string, passwordSalt: ?string}|null */
    private ?array $passwordInfo = null;

    public function __construct(private readonly CavokClient $client)
    {
    }

    /**
     * Ask the instance how the password has to be transmitted.
     *
     * @return array{passwordMethod: string, passwordSalt: ?string}
     * @throws InvalidResponseException
     */
    public function getPasswordInfo(bool $refresh = false): array
    {
        if ($this->passwordInfo !== null && !$refresh) {
            return $this->passwordInfo;
        }

        $data = $this->client->decode(
            $this->client->request('GET', self::PATH_PASSWORD_INFO, [], false)
        );

        $method = $data['passwordMethod'] ?? null;

        return $this->passwordInfo = [
            'passwordMethod' => is_string($method) && $method !== '' ? $method : self::METHOD_MD5,
            'passwordSalt' => isset($data['passwordSalt']) && is_string($data['passwordSalt'])
                ? $data['passwordSalt']
                : null,
        ];
    }

    /**
     * Encode a password according to the instance's method.
     *
     * @param string|null $salt base64-encoded salt from GET /passwordInfo; required for CRYPTSHA3
     *
     * @throws NotAuthorizedException when the method needs support we do not have
     * @throws InvalidResponseException when CRYPTSHA3 comes without a usable salt
     */
    public function encodePassword(string $password, string $method, ?string $salt = null): string
    {
        return match ($method) {
            self::METHOD_PLAIN => $password,
            self::METHOD_MD5 => md5($password),
            self::METHOD_SHA3 => $this->keccak256($password . $this->decodeSalt($salt)),
            default => throw new NotAuthorizedException(
                sprintf('Cavok reported unknown password method "%s".', $method),
                1752581102
            ),
        };
    }

    /**
     * Decode the base64 salt. A silently ignored salt would hash the bare
     * password and turn a broken server answer into a plain "login incorrect".
     *
     * @throws InvalidResponseException when the salt is missing or not valid base64
     */
    private function decodeSalt(?string $salt): string
    {
        if ($salt === null || $salt === '') {
            throw new InvalidResponseException(
                'Cavok requires CRYPTSHA3 passwords but reported no password salt.',
                1752581104
            );
        }

        $decoded = base64_decode($salt, true);
        if ($decoded === false) {
            throw new InvalidResponseException(
                sprintf('Cavok reported a password salt that is not valid base64: "%s".', $salt),
                1752581105
            );
        }

        return $decoded;
    }

    /**
     * Log in and return the session id.
     *
     * @param string $otp one-time password, required when the account has 2FA enabled
     *
     * @throws NotAuthorizedException when credentials are rejected or no session id comes back
     * @throws InvalidResponseException on malformed responses
     */
    public function authorize(string $otp = ''): string
    {
        $options = $this->client->getOptions();

        if ($options->hashPassword) {
            $info = $this->getPasswordInfo();
            $password = $this->encodePassword($options->password, $info['passwordMethod'], $info['passwordSalt']);
        } else {
            $password = $options->password;
        }

        $payload = [
            'user' => $options->username,
            'password' => $password,
        ];
        if ($otp !== '') {
            $payload['otp'] = $otp;
        }

        $data = $this->client->decode(
            $this->client->request('POST', self::PATH, [RequestOptions::JSON => $payload], false)
        );

        $sessionId = $data['sessionID'] ?? null;
        if (!is_string($sessionId) || $sessionId === '') {
            throw new NotAuthorizedException(
                'Cavok login returned no session id for user "' . $options->username . '".',
                1752581100
            );
        }

        return $sessionId;
    }

    /** End the session server-side. Failures are not worth escalating. */
    public function logout(): void
    {
        try {
            $this->client->request('DELETE', self::PATH);
        } catch (Throwable) {
            // The session expires on its own; a failed logout changes nothing.
        }
        $this->client->setSessionId(null);
    }

    /**
     * Cavok's CRYPTSHA3 is original Keccak-256, not PHP's NIST hash('sha3-256') — different padding, not interchangeable.
     *
     * @throws NotAuthorizedException when no Keccak implementation is installed
     */
    private function keccak256(string $data): string
    {
        if (class_exists(Keccak::class)) {
            $hash = Keccak::hash($data, 256);
            return is_string($hash) ? $hash : '';
        }

        throw new NotAuthorizedException(
            'This Cavok instance requires CRYPTSHA3 (Keccak-256) passwords. '
            . 'Run "composer require kornrunner/keccak" to support it.',
            1752581103
        );
    }
}
