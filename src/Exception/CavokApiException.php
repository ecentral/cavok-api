<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Exception;

use RuntimeException;

/**
 * Base class for every exception this library throws, so callers can catch the whole surface.
 *
 * Cavok reports business errors as HTTP 500 with an envelope like `{"error":"SOAP-ENV:Server: 1001: \"Login incorrect.\""}`; the numeric code is the only stable thing to branch on ({@see getCavokErrorCode()}).
 */
abstract class CavokApiException extends RuntimeException
{
    /** Wrong username or password. */
    public const CAVOK_LOGIN_INCORRECT = 1001;

    /** Session id no longer accepted; Cavok expires sessions silently, so callers should log in again and retry once. */
    public const CAVOK_SESSION_INVALID = 1002;

    /** Account has 2FA enabled and the request carried no (valid) otp. */
    public const CAVOK_OTP_REQUIRED = 1051;

    private ?int $cavokErrorCode = null;
    private ?string $cavokErrorMessage = null;

    /**
     * Parse a Cavok error envelope into this exception, if the body is one.
     *
     * @param string $responseBody raw response body
     */
    public function withCavokError(string $responseBody): static
    {
        $data = json_decode($responseBody, true);
        $error = is_array($data) ? ($data['error'] ?? null) : null;
        if (!is_string($error)) {
            return $this;
        }

        $this->cavokErrorMessage = $error;
        if (preg_match('/:\s*(\d+):/', $error, $matches) === 1) {
            $this->cavokErrorCode = (int)$matches[1];
        }

        return $this;
    }

    /** The numeric Cavok error code (e.g. 1001), or null when the failure carried no error envelope. */
    public function getCavokErrorCode(): ?int
    {
        return $this->cavokErrorCode;
    }

    /** The raw Cavok error string, or null when the body was not an envelope. */
    public function getCavokErrorMessage(): ?string
    {
        return $this->cavokErrorMessage;
    }
}
