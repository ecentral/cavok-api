<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Tests\Endpoint;

use Fairway\CavokApi\Exception\TransportException;
use Fairway\CavokApi\Tests\CavokTestCase;
use GuzzleHttp\Psr7\Response;

final class DirectoryTest extends CavokTestCase
{
    public function testGetReturnsTheDirectory(): void
    {
        $client = $this->client([$this->json(['dirID' => '17782', 'name' => 'eCentral'])]);

        $dir = $client->directory()->get('17782');

        self::assertNotNull($dir);
        self::assertSame('eCentral', $dir['name']);
        self::assertStringContainsString('dir/17782', (string)$this->request()->getUri());
    }

    public function testGetReturnsNullOnNotFound(): void
    {
        $client = $this->client([new Response(404, [], 'not found')]);

        self::assertNull($client->directory()->get('999'));
    }

    public function testGetRethrowsRealFailures(): void
    {
        $client = $this->client([$this->cavokError(1099, 'Something broke.')]);

        $this->expectException(TransportException::class);
        $client->directory()->get('17782');
    }

    public function testGetSubDirectoriesReturnsAList(): void
    {
        $client = $this->client([$this->json([['dirID' => '1'], ['dirID' => '2']])]);

        $dirs = $client->directory()->getSubDirectories(0);

        self::assertCount(2, $dirs);
        self::assertStringContainsString('dir/0/dirs', (string)$this->request()->getUri());
    }

    public function testGetSubDirectoriesReturnsEmptyOnNotFound(): void
    {
        $client = $this->client([new Response(404, [], 'not found')]);

        self::assertSame([], $client->directory()->getSubDirectories('999'));
    }

    public function testGetIdByPathReturnsAString(): void
    {
        $client = $this->client([new Response(200, [], '17782')]);

        self::assertSame('17782', $client->directory()->getIdByPath('/DATA/eCentral'));
    }

    public function testGetIdByPathReturnsNullOnNotFound(): void
    {
        $client = $this->client([new Response(404, [], 'not found')]);

        self::assertNull($client->directory()->getIdByPath('/nope'));
    }

    public function testCreateSubDirectoryUsesPut(): void
    {
        $client = $this->client([$this->json([])]);

        $client->directory()->createSubDirectory('17782', 'Neu');

        self::assertSame('PUT', $this->request()->getMethod());
        self::assertStringContainsString('dir/17782/dir', (string)$this->request()->getUri());
        self::assertStringContainsString('name=Neu', (string)$this->request()->getUri());
    }

    public function testDeleteUsesDelete(): void
    {
        $client = $this->client([$this->json([])]);

        $client->directory()->delete('17782');

        self::assertSame('DELETE', $this->request()->getMethod());
        self::assertStringContainsString('dir/17782', (string)$this->request()->getUri());
    }
}
