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
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\NullLogger;

/** Entry point for the Cavok DAM REST API; session-based auth stores the session id and sends it as a Bearer token afterwards. */
class CavokClient implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private ClientInterface $httpClient;
    private ?string $sessionId = null;

    private ?Authorization $authorization = null;
    private ?Asset $asset = null;
    private ?Directory $directory = null;
    private ?Search $search = null;

    public function __construct(
        private readonly CavokClientOptions $options,
        ?ClientInterface $httpClient = null,
    ) {
        $this->httpClient = $httpClient ?? new GuzzleClient([
            'base_uri' => $options->getBaseUri(),
            'allow_redirects' => true,
            'timeout' => $options->timeout,
        ]);
        $this->logger = new NullLogger();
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
     * @return bool true on success; false when Cavok rejected the credentials
     * @throws CavokApiException on transport failures — a broken network is not a wrong password and must not become a plain "false"
     */
    public function authorize(string $otp = ''): bool
    {
        try {
            $this->sessionId = $this->authorization()->authorize($otp);
            return true;
        } catch (NotAuthorizedException $e) {
            $this->logger?->warning('Cavok authorization failed: ' . $e->getMessage(), [
                'user' => $this->options->username,
                'cavokErrorCode' => $e->getCavokErrorCode(),
            ]);
            $this->sessionId = null;
            return false;
        }
    }

    public function isAuthorized(): bool
    {
        return $this->sessionId !== null && $this->sessionId !== '';
    }

    public function getSessionId(): ?string
    {
        return $this->sessionId;
    }

    public function setSessionId(?string $sessionId): void
    {
        $this->sessionId = $sessionId;
    }

    public function authorization(): Authorization
    {
        return $this->authorization ??= new Authorization($this);
    }

    public function asset(): Asset
    {
        return $this->asset ??= new Asset($this);
    }

    public function directory(): Directory
    {
        return $this->directory ??= new Directory($this);
    }

    public function search(): Search
    {
        return $this->search ??= new Search($this);
    }

    /**
     * Perform a request against the Cavok API.
     *
     * @param string $method HTTP method
     * @param string $path path relative to the API base URI
     * @param array<string, mixed> $options Guzzle request options
     * @param bool $authenticated whether to attach the Bearer session token
     *
     * @throws NotAuthorizedException when an authenticated request is made without a session
     * @throws TransportException on transport errors or non-2xx responses
     */
    public function request(string $method, string $path, array $options = [], bool $authenticated = true): ResponseInterface
    {
        if ($authenticated) {
            if (!$this->isAuthorized()) {
                throw new NotAuthorizedException('No active Cavok session. Call authorize() first.', 1752581000);
            }
            $options['headers']['Authorization'] = 'Bearer ' . $this->sessionId;
        }

        // Inspect the status ourselves: Cavok signals business errors as HTTP 500 with the detail only in the body.
        $options['http_errors'] = false;

        try {
            $response = $this->httpClient->request($method, ltrim($path, '/'), $options);
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            throw (new TransportException(
                sprintf('Cavok request "%s %s" failed: %s', $method, $path, $e->getMessage()),
                1752581001,
                $e
            ));
        }

        $status = $response->getStatusCode();
        if ($status >= 200 && $status < 300) {
            return $response;
        }

        $body = (string)$response->getBody();
        $exception = (new TransportException(
            sprintf('Cavok request "%s %s" returned HTTP %d: %s', $method, $path, $status, $this->summarize($body)),
            1752581004
        ))->withCavokError($body);

        // A rejected login or dead session is an auth problem, not transport (even as a 500) — it must surface as NotAuthorizedException so the caller logs in again (see CavokRepository::withClient()).
        $code = $exception->getCavokErrorCode();

        if ($code === CavokApiException::CAVOK_LOGIN_INCORRECT
            || $code === CavokApiException::CAVOK_OTP_REQUIRED
            || $code === CavokApiException::CAVOK_SESSION_INVALID
        ) {
            throw (new NotAuthorizedException($exception->getMessage(), 1752581005))->withCavokError($body);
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
        } catch (\JsonException $e) {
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

    /** Keep exception messages readable when the body is an HTML error page. */
    private function summarize(string $body): string
    {
        $flat = trim((string)preg_replace('/\s+/', ' ', $body));
        return mb_strlen($flat) > 300 ? mb_substr($flat, 0, 300) . '…' : $flat;
    }
}
