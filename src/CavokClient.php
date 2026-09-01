<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi;

use Fairway\CavokApi\Endpoint\Asset\Asset;
use Fairway\CavokApi\Endpoint\Authorization\Authorization;
use Fairway\CavokApi\Endpoint\Directory\Directory;
use Fairway\CavokApi\Endpoint\Search\Search;
use Fairway\CavokApi\Exception\CavokApiException;
use Fairway\CavokApi\Exception\InvalidResponseException;
use Fairway\CavokApi\Exception\NotAuthorizedException;
use Fairway\CavokApi\Exception\TransportException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Entry point for the Cavok DAM REST API.
 *
 * Authentication is session based: {@see authorize()} stores the session id,
 * every authenticated request afterwards sends it as a Bearer token.
 *
 * Every request, response status and failure is reported to the PSR-3 logger
 * (debug for the request/response pair, warning for rejected requests, error
 * for transport failures). Without {@see setLogger()} a NullLogger is used.
 */
class CavokClient implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /** Maximum length of a response body quoted inside an exception message. */
    private const MAX_BODY_EXCERPT_LENGTH = 300;

    private readonly ClientInterface $httpClient;
    private ?string $sessionId = null;

    private readonly Authorization $authorization;
    private readonly Asset $asset;
    private readonly Directory $directory;
    private readonly Search $search;

    public function __construct(
        private readonly CavokClientOptions $options,
        ?ClientInterface $httpClient = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->httpClient = $httpClient ?? new GuzzleClient([
            'base_uri' => $options->getBaseUri(),
            'allow_redirects' => true,
            'timeout' => $options->timeout,
        ]);
        $this->logger = $logger ?? new NullLogger();

        $this->authorization = new Authorization($this);
        $this->asset = new Asset($this);
        $this->directory = new Directory($this);
        $this->search = new Search($this);
    }

    public function getOptions(): CavokClientOptions
    {
        return $this->options;
    }

    public function getHttpClient(): ClientInterface
    {
        return $this->httpClient;
    }

    /**
     * Log in and store the session id.
     *
     * @param string $otp one-time password, when the account has 2FA enabled
     *
     * @throws NotAuthorizedException when Cavok rejected the credentials (the session is cleared)
     * @throws CavokApiException on transport failures or malformed responses
     */
    public function authorize(string $otp = ''): void
    {
        try {
            $this->sessionId = $this->authorization->authorize($otp);
        } catch (NotAuthorizedException $e) {
            $this->sessionId = null;
            $this->logger?->warning('Cavok authorization failed: ' . $e->getMessage(), [
                'user' => $this->options->username,
                'cavokErrorCode' => $e->getCavokErrorCode(),
            ]);
            throw $e;
        }

        $this->logger?->info('Cavok authorization succeeded.', ['user' => $this->options->username]);
    }

    /**
     * Whether a session id is present. This is a local check only: the session
     * may have expired server-side, which surfaces as a NotAuthorizedException
     * on the next authenticated request.
     */
    public function hasSession(): bool
    {
        return $this->sessionId !== null && $this->sessionId !== '';
    }

    public function getSessionId(): ?string
    {
        return $this->sessionId;
    }

    /** Restore a session id obtained earlier (e.g. from a persistent store) or clear it with null. */
    public function setSessionId(?string $sessionId): void
    {
        $this->sessionId = $sessionId;
    }

    public function authorization(): Authorization
    {
        return $this->authorization;
    }

    public function asset(): Asset
    {
        return $this->asset;
    }

    public function directory(): Directory
    {
        return $this->directory;
    }

    public function search(): Search
    {
        return $this->search;
    }

    /**
     * Perform a request against the Cavok API.
     *
     * @param string $method HTTP method
     * @param string $path path relative to the API base URI
     * @param array<string, mixed> $options Guzzle request options
     * @param bool $authenticated whether to attach the Bearer session token
     *
     * @throws NotAuthorizedException when an authenticated request is made without a session, or Cavok rejects the session/credentials
     * @throws TransportException on transport errors or non-2xx responses
     */
    public function request(string $method, string $path, array $options = [], bool $authenticated = true): ResponseInterface
    {
        if ($authenticated) {
            if (!$this->hasSession()) {
                throw new NotAuthorizedException('No active Cavok session. Call authorize() first.', 1752581000);
            }
            $headers = is_array($options['headers'] ?? null) ? $options['headers'] : [];
            $headers['Authorization'] = 'Bearer ' . $this->sessionId;
            $options['headers'] = $headers;
        }

        // Inspect the status ourselves: Cavok signals business errors as HTTP 500 with the detail only in the body.
        $options['http_errors'] = false;

        $this->logger?->debug(sprintf('Cavok request %s %s', $method, $path), ['authenticated' => $authenticated]);

        try {
            $response = $this->httpClient->request($method, ltrim($path, '/'), $options);
        } catch (GuzzleException $e) {
            $this->logger?->error(sprintf('Cavok request %s %s failed: %s', $method, $path, $e->getMessage()));
            throw new TransportException(
                sprintf('Cavok request "%s %s" failed: %s', $method, $path, $e->getMessage()),
                1752581001,
                $e
            );
        }

        $status = $response->getStatusCode();
        if ($status >= 200 && $status < 300) {
            $this->logger?->debug(sprintf('Cavok response %s %s: HTTP %d', $method, $path, $status));
            return $response;
        }

        $body = (string)$response->getBody();
        $exception = (new TransportException(
            sprintf('Cavok request "%s %s" returned HTTP %d: %s', $method, $path, $status, $this->summarize($body)),
            1752581004
        ))->withCavokError($body);

        $this->logger?->warning(sprintf('Cavok response %s %s: HTTP %d', $method, $path, $status), [
            'cavokErrorCode' => $exception->getCavokErrorCode(),
            'cavokErrorMessage' => $exception->getCavokErrorMessage(),
        ]);

        // A rejected login or dead session is an auth problem, not transport (even as a 500) — it must surface as NotAuthorizedException so the caller logs in again (see CavokRepository::withClient()).
        $code = $exception->getCavokErrorCode();

        if ($code === CavokApiException::CAVOK_LOGIN_INCORRECT
            || $code === CavokApiException::CAVOK_OTP_REQUIRED
            || $code === CavokApiException::CAVOK_SESSION_INVALID
        ) {
            throw (new NotAuthorizedException($exception->getMessage(), 1752581005, $exception))->withCavokError($body);
        }

        throw $exception;
    }

    /**
     * Decode a JSON response body into an array.
     *
     * @return array<mixed>
     * @throws InvalidResponseException on invalid JSON
     */
    public function decode(ResponseInterface $response): array
    {
        $body = (string)$response->getBody();
        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidResponseException(
                'Cavok returned invalid JSON: ' . $e->getMessage() . ' — body: ' . $this->summarize($body),
                1752581002,
                $e
            );
        }
        if (!is_array($data)) {
            throw new InvalidResponseException(
                'Cavok returned a non-array JSON payload: ' . $this->summarize($body),
                1752581003
            );
        }
        return $data;
    }

    /**
     * Reduce a response body to a short, readable excerpt for exception messages.
     *
     * Error pages from the web server in front of Cavok are HTML: markup is
     * stripped and entities decoded so the visible text survives, then
     * whitespace is collapsed and the result cut to {@see MAX_BODY_EXCERPT_LENGTH}.
     */
    private function summarize(string $body): string
    {
        $text = $body;
        if (preg_match('/<(?:html|body|head|title|h1|p|div)\b/i', $text) === 1) {
            $text = (string)preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $text);
            // Tags become spaces (not nothing) so adjacent text nodes do not run into each other.
            $text = html_entity_decode((string)preg_replace('/<[^>]*>/', ' ', $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $flat = trim((string)preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($flat) <= self::MAX_BODY_EXCERPT_LENGTH) {
            return $flat;
        }

        return mb_substr($flat, 0, self::MAX_BODY_EXCERPT_LENGTH) . '…';
    }
}
