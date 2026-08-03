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
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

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
            new \GuzzleHttp\Exception\ConnectException('Connection refused', new Request('GET', 'dir/0')),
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
        self::assertFalse($client->isAuthorized());

        $client->setSessionId('abc');
        self::assertTrue($client->isAuthorized());
        self::assertSame('abc', $client->getSessionId());

        $client->setSessionId(null);
        self::assertFalse($client->isAuthorized());
    }
}
