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
}
