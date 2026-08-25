<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Tests\Endpoint;

use Fairway\CavokApi\Endpoint\Asset\CavokAction;
use Fairway\CavokApi\Exception\NotAuthorizedException;
use Fairway\CavokApi\Tests\CavokTestCase;
use GuzzleHttp\Psr7\Response;

final class AssetTest extends CavokTestCase
{
    public function testGetReturnsTheAsset(): void
    {
        $client = $this->client([$this->json(['treeID' => '39507'])]);

        $asset = $client->asset()->get('39507');

        self::assertNotNull($asset);
        self::assertSame('39507', $asset['treeID']);
    }

    public function testGetReturnsNullOnNotFound(): void
    {
        $client = $this->client([new Response(404, [], 'not found')]);

        self::assertNull($client->asset()->get('999'));
    }

    public function testGetIdByPathReturnsAString(): void
    {
        $client = $this->client([new Response(200, [], '39507')]);

        self::assertSame('39507', $client->asset()->getIdByPath('/DATA/eCentral/foo.jpg'));
    }

    public function testFlattenMetadataDecodesBase64Values(): void
    {
        $client = $this->client([]);

        $flat = $client->asset()->flattenMetadata([
            'metaData' => [
                ['metaID' => '0', 'metaValue' => [base64_encode('titelbild.jpg')]],
                ['metaID' => '5', 'metaValue' => [base64_encode('rot'), base64_encode('blau')]],
                ['metaID' => '9', 'metaValue' => []],
                ['noMetaId' => true],
            ],
        ]);

        self::assertSame([
            '0' => 'titelbild.jpg',
            '5' => 'rot,blau',
        ], $flat);
    }

    public function testGetActionsFiltersMalformedEntries(): void
    {
        $client = $this->client([$this->json([
            ['actionID' => '36', 'name' => 'Download', 'url' => 'https://cavok.example/soap//getfile?action=36'],
            ['name' => 'no id or url'],
        ])]);

        $actions = $client->asset()->getActions('39507');

        self::assertCount(1, $actions);
        self::assertSame('36', $actions[0]['actionID']);
    }

    public function testHasActionChecksAvailability(): void
    {
        $client = $this->client([$this->json([
            ['actionID' => '36', 'name' => 'Download', 'url' => 'https://cavok.example/soap//getfile?action=36'],
        ])]);

        self::assertTrue($client->asset()->hasAction('39507', CavokAction::DownloadOriginal));
    }

    public function testExecuteActionSubstitutesPlaceholdersPositionally(): void
    {
        $url = 'https://cavok.example/soap//getfile?sid=SID&action=9&asset=42'
            . '&param=[new name]&param=[overwrite]&logaction=[logaction]';
        $client = $this->client([
            $this->json([['actionID' => '9', 'name' => 'Rename', 'url' => $url]]),
            new Response(200, [], 'ok'),
        ]);

        $client->asset()->executeAction('42', '9', ['neu.jpg', '1'], 'typo3-fal');

        $called = (string)$this->request(1)->getUri();
        self::assertStringContainsString('param=neu.jpg', $called);
        self::assertStringContainsString('param=1', $called);
        self::assertStringContainsString('logaction=typo3-fal', $called);
        self::assertStringNotContainsString('[', $called, 'No placeholder may survive substitution.');
    }

    public function testExecuteActionRejectsUnavailableAction(): void
    {
        $client = $this->client([$this->json([
            ['actionID' => '36', 'name' => 'Download', 'url' => 'https://cavok.example/soap//getfile?action=36'],
        ])]);

        $this->expectException(NotAuthorizedException::class);
        $client->asset()->delete('42');
    }

    public function testDownloadCallsDownloadAction(): void
    {
        $url = 'https://cavok.example/soap//getfile?sid=SID&action=36&asset=42&logaction=[logaction]&';
        $client = $this->client([
            $this->json([['actionID' => '36', 'name' => 'Download', 'url' => $url]]),
            new Response(200, ['Content-Type' => 'image/jpeg'], 'binary'),
        ]);

        $response = $client->asset()->download('42');

        self::assertSame('binary', (string)$response->getBody());
        self::assertStringContainsString('action=36', (string)$this->request(1)->getUri());
    }
}
