<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Tests\Endpoint;

use Fairway\CavokApi\Tests\CavokTestCase;

final class SearchTest extends CavokTestCase
{
    public function testInDirectoryShortCircuitsOnZeroResults(): void
    {
        $client = $this->client([$this->json(['assetCount' => 0, 'dirCount' => 0])]);

        $result = $client->search()->inDirectory('17782');

        self::assertSame(['assets' => [], 'total' => 0, 'remaining' => 0], $result);
        self::assertSame(1, $this->requestCount(), 'A zero count must not trigger a fetch.');
    }

    public function testInDirectoryEstablishesThenFetches(): void
    {
        $client = $this->client([
            $this->json(['assetCount' => 2]),
            $this->json(['assetResult' => [
                'assets' => [['treeID' => '1'], ['treeID' => '2']],
                'remainingResults' => 0,
            ]]),
        ]);

        $result = $client->search()->inDirectory('17782', pageSize: 50);

        self::assertSame(2, $result['total']);
        self::assertCount(2, $result['assets']);
        self::assertSame(0, $result['remaining']);

        self::assertSame('POST', $this->request(0)->getMethod());
        $payload = json_decode((string)$this->request(0)->getBody(), true);
        self::assertSame(17782, $payload['params']['topDirID']);
        self::assertIsArray($payload['params']['sortCode']);
        self::assertSame('SORTFSNAME', $payload['params']['sortCode']['type']);

        self::assertSame('GET', $this->request(1)->getMethod());
        self::assertStringContainsString('page=1', (string)$this->request(1)->getUri());
    }

    public function testAllInDirectoryFollowsPaging(): void
    {
        $client = $this->client([
            $this->json(['assetCount' => 3]),
            $this->json(['assetResult' => [
                'assets' => [['treeID' => '1'], ['treeID' => '2']],
                'remainingResults' => 1,
            ]]),
            $this->json(['assetResult' => [
                'assets' => [['treeID' => '3']],
                'remainingResults' => 0,
            ]]),
        ]);

        $assets = $client->search()->allInDirectory('17782', pageSize: 2);

        self::assertCount(3, $assets);
        self::assertSame(3, $this->requestCount());
    }

    public function testFetchPageClampsPageToOne(): void
    {
        $client = $this->client([
            $this->json(['assetResult' => ['assets' => [], 'remainingResults' => 0]]),
        ]);

        $client->search()->fetchPage(0);

        self::assertStringContainsString('page=1', (string)$this->request()->getUri());
    }

    public function testByTextEstablishesAdvancedSearchThenFetches(): void
    {
        $client = $this->client([
            $this->json(['assetCount' => 3]),
            $this->json(['assetResult' => [
                'assets' => [['treeID' => '1'], ['treeID' => '2']],
                'remainingResults' => 1,
            ]]),
        ]);

        $result = $client->search()->byText('natur', pageSize: 2, item: \Fairway\CavokApi\Endpoint\Search\Search::ITEM_ALL);

        self::assertSame(3, $result['total']);
        self::assertCount(2, $result['assets']);
        self::assertSame(1, $result['remaining']);

        self::assertSame('POST', $this->request(0)->getMethod());
        $payload = json_decode((string)$this->request(0)->getBody(), true);
        self::assertSame('advanced', $payload['searchBy']);
        self::assertSame('SEARCHALL', $payload['params']['searchParams'][0]['item']);
        self::assertSame('CONTAINS', $payload['params']['searchParams'][0]['operator']);
        self::assertSame('natur', $payload['params']['searchParams'][0]['object']);
        // The spec's "achStyle" is wrong; the server wants "archStyle".
        self::assertArrayHasKey('archStyle', $payload['params']);
        self::assertArrayNotHasKey('achStyle', $payload['params']);

        self::assertSame('GET', $this->request(1)->getMethod());
    }

    public function testByTextShortCircuitsOnZeroResults(): void
    {
        $client = $this->client([$this->json(['assetCount' => 0])]);

        $result = $client->search()->byText('nothingmatches');

        self::assertSame(['assets' => [], 'total' => 0, 'remaining' => 0], $result);
        self::assertSame(1, $this->requestCount());
    }
}
