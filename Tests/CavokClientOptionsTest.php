<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Tests;

use Fairway\CavokApi\CavokClientOptions;
use Fairway\CavokApi\Exception\ConfigurationException;
use PHPUnit\Framework\TestCase;

final class CavokClientOptionsTest extends TestCase
{
    public function testBaseUriGetsATrailingSlash(): void
    {
        $options = new CavokClientOptions('https://cavok.example/rest', 'user', 'secret');
        self::assertSame('https://cavok.example/rest/', $options->getBaseUri());
    }

    public function testBaseUriDoesNotDoubleTheSlash(): void
    {
        $options = new CavokClientOptions('https://cavok.example/rest/', 'user', 'secret');
        self::assertSame('https://cavok.example/rest/', $options->getBaseUri());
    }

    public function testHostIsExtractedFromTheUrl(): void
    {
        $options = new CavokClientOptions('https://cavok.example/rest', 'user', 'secret');
        self::assertSame('cavok.example', $options->getHost());
    }

    public function testEmptyUrlIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new CavokClientOptions('   ', 'user', 'secret');
    }

    public function testMalformedUrlIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new CavokClientOptions('not a url', 'user', 'secret');
    }

    public function testEmptyUsernameIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new CavokClientOptions('https://cavok.example/rest', '  ', 'secret');
    }

    public function testLanguageIdBelowOneIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new CavokClientOptions('https://cavok.example/rest', 'user', 'secret', 0);
    }

    public function testNegativeLanguageIdIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new CavokClientOptions('https://cavok.example/rest', 'user', 'secret', -5);
    }

    public function testLanguageIdOneIsAccepted(): void
    {
        $options = new CavokClientOptions('https://cavok.example/rest', 'user', 'secret', 1);
        self::assertSame(1, $options->languageId);
    }

    public function testLanguageIdDefaultsToTheDefaultConstant(): void
    {
        $options = new CavokClientOptions('https://cavok.example/rest', 'user', 'secret');
        self::assertSame(CavokClientOptions::DEFAULT_LANGUAGE_ID, $options->languageId);
    }

    public function testEmptyPasswordIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new CavokClientOptions('https://cavok.example/rest', 'user', '');
    }

    public function testWhitespacePasswordIsAccepted(): void
    {
        // Passwords are not trimmed: a leading or trailing blank is part of the credential.
        $options = new CavokClientOptions('https://cavok.example/rest', 'user', ' secret ');
        self::assertSame(' secret ', $options->password);
    }

    public function testZeroTimeoutIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new CavokClientOptions('https://cavok.example/rest', 'user', 'secret', timeout: 0.0);
    }

    public function testNegativeTimeoutIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        new CavokClientOptions('https://cavok.example/rest', 'user', 'secret', timeout: -1.0);
    }

    public function testTimeoutDefaultsToTheDefaultConstant(): void
    {
        $options = new CavokClientOptions('https://cavok.example/rest', 'user', 'secret');
        self::assertSame(CavokClientOptions::DEFAULT_TIMEOUT, $options->timeout);
    }

    public function testCustomTimeoutIsKept(): void
    {
        $options = new CavokClientOptions('https://cavok.example/rest', 'user', 'secret', timeout: 2.5);
        self::assertSame(2.5, $options->timeout);
    }
}
