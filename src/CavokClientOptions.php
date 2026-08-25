<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi;

use Fairway\CavokApi\Exception\ConfigurationException;

/**
 * Connection settings for a Cavok instance.
 */
final class CavokClientOptions
{
    /** Cavok language id used for metadata when the caller does not pass one; 1 is the default language of every instance. */
    public const DEFAULT_LANGUAGE_ID = 1;

    /** Request timeout in seconds. */
    public const DEFAULT_TIMEOUT = 30.0;

    public function __construct(
        public readonly string $apiUrl,
        public readonly string $username,
        public readonly string $password,
        public readonly int $languageId = self::DEFAULT_LANGUAGE_ID,
        /** Whether to encode the password per GET /passwordInfo. False means "already encoded". */
        public readonly bool $hashPassword = true,
        public readonly float $timeout = self::DEFAULT_TIMEOUT,
    ) {
        if (trim($apiUrl) === '') {
            throw new ConfigurationException('Cavok API URL must not be empty.', 1752582000);
        }
        if (!filter_var(rtrim($apiUrl, '/'), FILTER_VALIDATE_URL)) {
            throw new ConfigurationException(
                sprintf('Cavok API URL "%s" is not a valid URL.', $apiUrl),
                1752582001
            );
        }
        if (trim($username) === '') {
            throw new ConfigurationException('Cavok API username must not be empty.', 1752582002);
        }
        if ($languageId < 1) {
            throw new ConfigurationException(
                sprintf('Cavok language id must be 1 or greater, got %d.', $languageId),
                1752582003
            );
        }
        if ($password === '') {
            throw new ConfigurationException('Cavok API password must not be empty.', 1752582004);
        }
        if ($timeout <= 0.0) {
            throw new ConfigurationException(
                sprintf('Cavok request timeout must be greater than 0 seconds, got %s.', $timeout),
                1752582005
            );
        }
    }

    /** Base URI with a guaranteed trailing slash, as Guzzle expects. */
    public function getBaseUri(): string
    {
        return rtrim($this->apiUrl, '/') . '/';
    }

    /** Host of the instance. */
    public function getHost(): string
    {
        return (string)parse_url($this->getBaseUri(), PHP_URL_HOST);
    }
}
