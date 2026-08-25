<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Tests\Endpoint;

use Fairway\CavokApi\Endpoint\Authorization\Authorization;
use Fairway\CavokApi\Exception\InvalidResponseException;
use Fairway\CavokApi\Exception\NotAuthorizedException;
use Fairway\CavokApi\Tests\CavokTestCase;

final class AuthorizationTest extends CavokTestCase
{
    public function testGetPasswordInfoParsesMethodAndSalt(): void
    {
        $client = $this->client([
            $this->json(['passwordMethod' => 'CRYPTSHA3', 'passwordSalt' => 'c2FsdA==']),
        ], authorized: false);

        $info = $client->authorization()->getPasswordInfo();

        self::assertSame('CRYPTSHA3', $info['passwordMethod']);
        self::assertSame('c2FsdA==', $info['passwordSalt']);
        self::assertStringContainsString('passwordInfo', (string)$this->request()->getUri());
    }

    public function testGetPasswordInfoIsCached(): void
    {
        $client = $this->client([
            $this->json(['passwordMethod' => 'CRYPTMD5', 'passwordSalt' => null]),
        ], authorized: false);

        $auth = $client->authorization();
        $auth->getPasswordInfo();
        $auth->getPasswordInfo();

        self::assertSame(1, $this->requestCount(), 'The second call must be served from cache.');
    }

    public function testEncodePasswordPlainAndMd5(): void
    {
        $auth = $this->client([], authorized: false)->authorization();

        self::assertSame('secret', $auth->encodePassword('secret', Authorization::METHOD_PLAIN));
        self::assertSame(md5('secret'), $auth->encodePassword('secret', Authorization::METHOD_MD5));
    }

    public function testEncodePasswordRejectsUnknownMethod(): void
    {
        $auth = $this->client([], authorized: false)->authorization();

        $this->expectException(NotAuthorizedException::class);
        $auth->encodePassword('secret', 'CRYPTWHAT');
    }

    public function testSha3WithoutKeccakIsRejected(): void
    {
        if (class_exists(\kornrunner\Keccak::class)) {
            self::markTestSkipped('kornrunner/keccak is installed, so CRYPTSHA3 is supported.');
        }

        $auth = $this->client([], authorized: false)->authorization();

        $this->expectException(NotAuthorizedException::class);
        $auth->encodePassword('secret', Authorization::METHOD_SHA3, base64_encode('salt'));
    }

    public function testSha3WithoutSaltIsRejected(): void
    {
        $auth = $this->client([], authorized: false)->authorization();

        $this->expectException(InvalidResponseException::class);
        $auth->encodePassword('secret', Authorization::METHOD_SHA3, null);
    }

    public function testSha3WithInvalidBase64SaltIsRejected(): void
    {
        $auth = $this->client([], authorized: false)->authorization();

        $this->expectException(InvalidResponseException::class);
        $auth->encodePassword('secret', Authorization::METHOD_SHA3, 'not base64!');
    }

    public function testSha3WithKeccakHashesPasswordAndSalt(): void
    {
        if (!class_exists(\kornrunner\Keccak::class)) {
            self::markTestSkipped('kornrunner/keccak is not installed.');
        }

        $auth = $this->client([], authorized: false)->authorization();

        self::assertSame(
            \kornrunner\Keccak::hash('secretsalt', 256),
            $auth->encodePassword('secret', Authorization::METHOD_SHA3, base64_encode('salt'))
        );
    }

    public function testAuthorizeAsksForPasswordInfoThenLogsIn(): void
    {
        $client = $this->client([
            $this->json(['passwordMethod' => 'CRYPTMD5', 'passwordSalt' => null]),
            $this->json(['sessionID' => 'SID-XYZ']),
        ], authorized: false);

        $sessionId = $client->authorization()->authorize();

        self::assertSame('SID-XYZ', $sessionId);
        self::assertSame(2, $this->requestCount());
        self::assertStringContainsString('passwordInfo', (string)$this->request(0)->getUri());
        self::assertStringContainsString('session', (string)$this->request(1)->getUri());

        self::assertSame(md5('secret'), $this->payload(1, 'password'));
        self::assertArrayNotHasKey('otp', $this->payloadArray(1));
    }

    public function testAuthorizeWithoutHashingSkipsPasswordInfo(): void
    {
        $client = $this->client([
            $this->json(['sessionID' => 'SID-XYZ']),
        ], authorized: false, hashPassword: false);

        $client->authorization()->authorize();

        self::assertSame(1, $this->requestCount(), 'No passwordInfo lookup when hashing is off.');
        self::assertSame('secret', $this->payload(0, 'password'));
    }

    public function testAuthorizePassesOtpWhenGiven(): void
    {
        $client = $this->client([
            $this->json(['sessionID' => 'SID-XYZ']),
        ], authorized: false, hashPassword: false);

        $client->authorization()->authorize('123456');

        self::assertSame('123456', $this->payload(0, 'otp'));
    }

    public function testAuthorizeWithoutSessionIdFails(): void
    {
        $client = $this->client([
            $this->json(['somethingElse' => true]),
        ], authorized: false, hashPassword: false);

        $this->expectException(NotAuthorizedException::class);
        $client->authorization()->authorize();
    }

    public function testLogoutSwallowsFailuresAndClearsSession(): void
    {
        $client = $this->client([
            $this->cavokError(1002, 'Session invalid.'),
        ]);

        $client->authorization()->logout();

        self::assertNull($client->getSessionId());
    }
}
