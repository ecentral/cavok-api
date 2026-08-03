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
    public function __construct(
        public readonly string $apiUrl,
        public readonly string $username,
        public readonly string $password,
        public readonly int $languageId = 1,
        /** Whether to encode the password per GET /passwordInfo. False means "already encoded". */
        public readonly bool $hashPassword = true,
        public readonly float $timeout = 30.0,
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
