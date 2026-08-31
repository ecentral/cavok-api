<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Tests;

use Fairway\CavokApi\CavokClient;
use Fairway\CavokApi\CavokClientOptions;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Builds a CavokClient on a Guzzle MockHandler so endpoints run against canned
 * JSON without a network call; a session id is set by default to keep the
 * login out of the recorded request list.
 */
abstract class CavokTestCase extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    protected array $history = [];

    /**
     * @param array<int, Response|Throwable> $responses
     */
    protected function client(array $responses, bool $authorized = true, bool $hashPassword = true): CavokClient
    {
        $this->history = [];

        $stack = HandlerStack::create(new MockHandler($responses));
        // PHPStan sees Guzzle's by-reference container type as broader than the array it actually writes here.
        // @phpstan-ignore-next-line assign.propertyType
        $stack->push(Middleware::history($this->history));

        $client = new CavokClient(
            new CavokClientOptions('https://cavok.example/rest', 'user', 'secret', 1, $hashPassword),
            new GuzzleClient(['handler' => $stack]),
        );

        if ($authorized) {
            $client->setSessionId('SID-123');
        }

        return $client;
    }

    /** A successful JSON response. */
    protected function json(mixed $data, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string)json_encode($data));
    }

    /** A Cavok business error: HTTP 500 with the SOAP-ENV envelope Cavok wraps its numeric error codes in. */
    protected function cavokError(int $code, string $message, int $status = 500): Response
    {
        return new Response($status, [], (string)json_encode([
            'error' => sprintf('SOAP-ENV:Server: %d: "%s"', $code, $message),
        ]));
    }

    protected function request(int $index = 0): RequestInterface
    {
        $request = $this->history[$index]['request'] ?? null;
        if (!$request instanceof RequestInterface) {
            throw new UnexpectedValueException('Recorded Guzzle history entry does not contain a request.');
        }

        return $request;
    }

    protected function requestCount(): int
    {
        return count($this->history);
    }

    /**
     * Decoded JSON body of a recorded request, optionally descending into nested keys.
     *
     * @param string|int ...$path keys to descend into; every level on the way must be an array
     */
    protected function payload(int $index, string|int ...$path): mixed
    {
        $value = json_decode((string)$this->request($index)->getBody(), true);
        foreach ($path as $key) {
            self::assertIsArray($value, sprintf('Payload path "%s" is not an array.', implode('.', $path)));
            self::assertArrayHasKey($key, $value, sprintf('Payload has no key "%s".', implode('.', $path)));
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * Like {@see payload()}, but asserts that the value reached is an array.
     *
     * @return array<mixed>
     */
    protected function payloadArray(int $index, string|int ...$path): array
    {
        $value = $this->payload($index, ...$path);
        self::assertIsArray($value);

        return $value;
    }
}
