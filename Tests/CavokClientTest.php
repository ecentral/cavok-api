<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Tests;

use Fairway\CavokApi\Exception\InvalidResponseException;
use Fairway\CavokApi\Exception\NotAuthorizedException;
use Fairway\CavokApi\Exception\TransportException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Log\AbstractLogger;
use Stringable;

final class CavokClientTest extends CavokTestCase
{
    public function testAuthenticatedRequestAttachesTheBearerToken(): void
    {
        $client = $this->client([$this->json(['ok' => true])]);
        $client->request('GET', 'dir/0');

        self::assertSame('Bearer SID-123', $this->request()->getHeaderLine('Authorization'));
    }

    public function testAuthenticatedRequestWithoutSessionIsRejected(): void
    {
        $client = $this->client([$this->json([])], authorized: false);

        $this->expectException(NotAuthorizedException::class);
        $client->request('GET', 'dir/0');
    }

    public function testUnauthenticatedRequestSkipsTheToken(): void
    {
        $client = $this->client([$this->json(['method' => 'CRYPTMD5'])], authorized: false);
        $client->request('GET', 'passwordInfo', [], false);

        self::assertFalse($this->request()->hasHeader('Authorization'));
    }

    public function testLoginIncorrectBecomesNotAuthorized(): void
    {
        $client = $this->client([$this->cavokError(1001, 'Login incorrect.')]);

        $this->expectException(NotAuthorizedException::class);
        $client->request('GET', 'dir/0');
    }

    /** Regression: a dead session (1002) must surface as an authorization failure, not a transport one, or the repository never re-logs in and keeps hitting the stale session. */
    public function testInvalidSessionBecomesNotAuthorized(): void
    {
        $client = $this->client([$this->cavokError(1002, 'Session invalid.')]);

        try {
            $client->request('GET', 'dir/0');
            self::fail('Expected NotAuthorizedException for error 1002.');
        } catch (NotAuthorizedException $e) {
            self::assertSame(1002, $e->getCavokErrorCode());
        }
    }

    public function testOtpRequiredBecomesNotAuthorized(): void
    {
        $client = $this->client([$this->cavokError(1051, 'OTP required.')]);

        $this->expectException(NotAuthorizedException::class);
        $client->request('GET', 'dir/0');
    }

    public function testOtherBusinessErrorStaysTransport(): void
    {
        $client = $this->client([$this->cavokError(1435, 'Link with timeout in the past cannot be created.')]);

        try {
            $client->request('GET', 'dir/0');
            self::fail('Expected TransportException for a non-auth error.');
        } catch (TransportException $e) {
            self::assertSame(1435, $e->getCavokErrorCode());
        }
    }

    public function testNetworkFailureBecomesTransport(): void
    {
        $client = $this->client([
            new ConnectException('Connection refused', new Request('GET', 'dir/0')),
        ]);

        $this->expectException(TransportException::class);
        $client->request('GET', 'dir/0');
    }

    public function testDecodeReturnsAnArray(): void
    {
        $client = $this->client([$this->json(['a' => 1])]);
        $data = $client->decode($client->request('GET', 'dir/0'));

        self::assertSame(['a' => 1], $data);
    }

    public function testDecodeRejectsInvalidJson(): void
    {
        $client = $this->client([new Response(200, [], '{not json')]);

        $this->expectException(InvalidResponseException::class);
        $client->decode($client->request('GET', 'dir/0'));
    }

    public function testDecodeRejectsNonArrayJson(): void
    {
        $client = $this->client([new Response(200, [], '42')]);

        $this->expectException(InvalidResponseException::class);
        $client->decode($client->request('GET', 'dir/0'));
    }

    public function testSessionStateRoundTrips(): void
    {
        $client = $this->client([], authorized: false);
        self::assertFalse($client->hasSession());

        $client->setSessionId('abc');
        self::assertTrue($client->hasSession());
        self::assertSame('abc', $client->getSessionId());

        $client->setSessionId(null);
        self::assertFalse($client->hasSession());
    }

    public function testHasSessionIsFalseForAnEmptySessionId(): void
    {
        $client = $this->client([], authorized: false);
        $client->setSessionId('');

        self::assertFalse($client->hasSession());
    }

    public function testAuthorizeStoresTheSessionId(): void
    {
        $client = $this->client([
            $this->json(['passwordMethod' => 'CRYPTMD5', 'passwordSalt' => null]),
            $this->json(['sessionID' => 'SID-NEW']),
        ], authorized: false);

        $client->authorize();

        self::assertTrue($client->hasSession());
        self::assertSame('SID-NEW', $client->getSessionId());
    }

    public function testAuthorizeForwardsTheOtp(): void
    {
        $client = $this->client([
            $this->json(['sessionID' => 'SID-NEW']),
        ], authorized: false, hashPassword: false);

        $client->authorize('654321');

        self::assertSame('654321', $this->payload(0, 'otp'));
    }

    public function testAuthorizeWithRejectedCredentialsThrowsAndClearsTheSession(): void
    {
        $client = $this->client([
            $this->cavokError(1001, 'Login incorrect.'),
        ], authorized: false, hashPassword: false);
        $client->setSessionId('STALE');

        try {
            $client->authorize();
            self::fail('Expected NotAuthorizedException for a rejected login.');
        } catch (NotAuthorizedException $e) {
            self::assertSame(1001, $e->getCavokErrorCode());
            self::assertInstanceOf(TransportException::class, $e->getPrevious(), 'The HTTP failure must stay in the chain.');
        }

        self::assertFalse($client->hasSession());
        self::assertNull($client->getSessionId());
    }

    public function testAuthorizeWithoutSessionIdInTheResponseThrows(): void
    {
        $client = $this->client([
            $this->json(['somethingElse' => true]),
        ], authorized: false, hashPassword: false);

        $this->expectException(NotAuthorizedException::class);
        $client->authorize();
    }

    /** A broken network is not a wrong password: authorize() must not turn it into a NotAuthorizedException. */
    public function testAuthorizeKeepsTransportFailuresAsTransport(): void
    {
        $client = $this->client([
            new ConnectException('Connection refused', new Request('POST', 'session')),
        ], authorized: false, hashPassword: false);

        $this->expectException(TransportException::class);
        $client->authorize();
    }

    public function testAuthorizeLogsARejectedLogin(): void
    {
        $logger = new class () extends AbstractLogger {
            /** @var array<int, array{level: string, message: string}> */
            public array $records = [];

            public function log($level, Stringable|string $message, array $context = []): void
            {
                $this->records[] = ['level' => is_scalar($level) ? (string)$level : '', 'message' => (string)$message];
            }
        };
        $client = $this->client([
            $this->cavokError(1001, 'Login incorrect.'),
        ], authorized: false, hashPassword: false);
        $client->setLogger($logger);

        try {
            $client->authorize();
        } catch (NotAuthorizedException) {
        }

        $warnings = array_filter($logger->records, static fn (array $r): bool => $r['level'] === 'warning');
        self::assertNotEmpty($warnings, 'A rejected login must be logged as a warning.');
    }

    public function testSummarizeStripsHtmlErrorPages(): void
    {
        $html = '<html><head><title>502 Bad Gateway</title><style>body{color:red}</style></head>'
            . '<body><h1>502 Bad Gateway</h1><p>The upstream &amp; server is down.</p></body></html>';
        $client = $this->client([new Response(502, ['Content-Type' => 'text/html'], $html)]);

        try {
            $client->request('GET', 'dir/0');
            self::fail('Expected TransportException for HTTP 502.');
        } catch (TransportException $e) {
            self::assertStringContainsString('502 Bad Gateway The upstream & server is down.', $e->getMessage());
            self::assertStringNotContainsString('<', $e->getMessage());
            self::assertStringNotContainsString('color:red', $e->getMessage());
        }
    }
}
