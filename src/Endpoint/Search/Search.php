<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Endpoint\Search;

use Fairway\CavokApi\CavokClient;
use Fairway\CavokApi\Exception\InvalidResponseException;
use GuzzleHttp\RequestOptions;

/**
 * Asset search — two calls: POST /search establishes the result set in the session and returns counts,
 * GET /search then pages the rows ({@see inDirectory()} does both).
 *
 * Spec is wrong here, all verified live: directory is `topDirID` (not `dirID`); `sortCode` is an object, not an enum string; `page` is 1-based despite a component default of 0.
 */
final readonly class Search
{
    private const PATH = 'search';

    /** Sort by file system name — the closest match to what a file list shows. */
    public const SORT_NAME = 'SORTFSNAME';
    public const SORT_ID = 'SORTDBID';
    public const SORT_EXTENSION = 'SORTFSEXT';
    public const SORT_PATH = 'SORTFSPATH';

    /** How much of each row to return; TDALL pulls every metadata variant. */
    public const DATA_BASE = 'TDBASE';
    public const DATA_ICON = 'TDICON';
    public const DATA_ALL = 'TDALL';

    /** What a full-text term is matched against (SearchItem enum). */
    public const ITEM_NAME = 'SEARCHFSNAME';
    public const ITEM_ALL = 'SEARCHALL';
    public const ITEM_PATH = 'SEARCHFSPATH';

    public function __construct(private CavokClient $client)
    {
    }

    /**
     * Establish a search over one directory and return the first page of assets.
     *
     * @param int $page 1-based; page 0 is rejected by the server
     * @param string $dataFlag one of the DATA_* constants
     *
     * @return array{assets: array<int, array<mixed>>, total: int, remaining: int}
     * @throws InvalidResponseException
     */
    public function inDirectory(
        string $dirId,
        int $page = 1,
        int $pageSize = 50,
        bool $recursive = false,
        string $sort = self::SORT_NAME,
        bool $ascending = true,
        string $dataFlag = self::DATA_ALL,
        ?int $languageId = null,
    ): array {
        $languageId ??= $this->client->getOptions()->languageId;
        $page = max(1, $page);

        $counts = $this->establishDirectorySearch($dirId, $recursive, $sort, $ascending, $languageId);
        $total = self::toInt($counts['assetCount'] ?? 0);
        if ($total === 0) {
            return ['assets' => [], 'total' => 0, 'remaining' => 0];
        }

        return $this->fetchPage($page, $pageSize, $dataFlag, $languageId) + ['total' => $total];
    }

    /**
     * Run only the establishing call — useful when just the count is needed.
     *
     * @return array<string, mixed> {assetCount, dirCount, catCount}
     */
    public function establishDirectorySearch(
        string $dirId,
        bool $recursive = false,
        string $sort = self::SORT_NAME,
        bool $ascending = true,
        ?int $languageId = null,
    ): array {
        $languageId ??= $this->client->getOptions()->languageId;

        $payload = [
            'searchBy' => 'dir',
            'params' => [
                // topDirID, not dirID — the spec is wrong, the server rejects dirID.
                'topDirID' => (int)$dirId,
                'sortCode' => ['type' => $sort, 'id' => 0, 'ascending' => $ascending],
                'archStyle' => 'SHOWGROUPED',
                'masterChild' => 'MCALL',
                'langID' => $languageId,
                'recursive' => $recursive,
            ],
        ];

        $counts = $this->client->decode(
            $this->client->request('POST', self::PATH, [RequestOptions::JSON => $payload])
        );

        /** @var array<string, mixed> $counts */
        return $counts;
    }

    /**
     * Page through the result set established by the previous POST.
     *
     * @return array{assets: array<int, array<mixed>>, remaining: int}
     */
    public function fetchPage(
        int $page = 1,
        int $pageSize = 50,
        string $dataFlag = self::DATA_ALL,
        ?int $languageId = null,
    ): array {
        $languageId ??= $this->client->getOptions()->languageId;

        $query = http_build_query([
            'page' => max(1, $page),
            'pageSize' => max(1, $pageSize),
            'useDirs' => 'false',
            'useCats' => 'false',
            'dataFlag' => $dataFlag,
            'langID' => $languageId,
        ]);

        $data = $this->client->decode($this->client->request('GET', self::PATH . '?' . $query));

        $assetResult = is_array($data['assetResult'] ?? null) ? $data['assetResult'] : [];
        /** @var array<int, array<mixed>> $assets */
        $assets = is_array($assetResult['assets'] ?? null) ? $assetResult['assets'] : [];
        return [
            'assets' => $assets,
            'remaining' => self::toInt($assetResult['remainingResults'] ?? 0),
        ];
    }

    /**
     * Fetch every asset of a directory, following the paging until exhausted — one call per page, never one per asset.
     *
     * @return array<int, array<mixed>>
     */
    public function allInDirectory(
        string $dirId,
        bool $recursive = false,
        int $pageSize = 100,
        string $dataFlag = self::DATA_ALL,
        ?int $languageId = null,
    ): array {
        $languageId ??= $this->client->getOptions()->languageId;

        $counts = $this->establishDirectorySearch($dirId, $recursive, self::SORT_NAME, true, $languageId);
        $total = self::toInt($counts['assetCount'] ?? 0);
        if ($total === 0) {
            return [];
        }

        $assets = [];
        $page = 1;
        do {
            $result = $this->fetchPage($page, $pageSize, $dataFlag, $languageId);
            $assets = array_merge($assets, $result['assets']);
            $page++;
            // Guard against a server that keeps reporting leftovers.
            if ($result['assets'] === []) {
                break;
            }
        } while (count($assets) < $total && $result['remaining'] > 0);

        return $assets;
    }

    /**
     * Full-text search across the instance and return one page of assets. Same two-stage POST-then-GET flow as
     * {@see inDirectory()}, only the establishing call carries a text term instead of a directory.
     *
     * @param int $page 1-based; page 0 is rejected by the server
     * @param string $item one of the ITEM_* constants — what the term is matched against
     * @param string $dataFlag one of the DATA_* constants
     *
     * @return array{assets: array<int, array<mixed>>, total: int, remaining: int}
     * @throws InvalidResponseException
     */
    public function byText(
        string $text,
        int $page = 1,
        int $pageSize = 50,
        string $item = self::ITEM_NAME,
        string $sort = self::SORT_NAME,
        bool $ascending = true,
        string $dataFlag = self::DATA_ALL,
        ?int $languageId = null,
    ): array {
        $languageId ??= $this->client->getOptions()->languageId;
        $page = max(1, $page);

        $counts = $this->establishTextSearch($text, $item, $sort, $ascending, $languageId);
        $total = self::toInt($counts['assetCount'] ?? 0);
        if ($total === 0) {
            return ['assets' => [], 'total' => 0, 'remaining' => 0];
        }

        return $this->fetchPage($page, $pageSize, $dataFlag, $languageId) + ['total' => $total];
    }

    /**
     * Run only the establishing call of a full-text search. The key is `archStyle`, not the spec's `achStyle` — the server rejects the latter (verified live).
     *
     * @return array<string, mixed> {assetCount, dirCount, catCount}
     */
    public function establishTextSearch(
        string $text,
        string $item = self::ITEM_NAME,
        string $sort = self::SORT_NAME,
        bool $ascending = true,
        ?int $languageId = null,
    ): array {
        $languageId ??= $this->client->getOptions()->languageId;

        $payload = [
            'searchBy' => 'advanced',
            'params' => [
                'searchParams' => [[
                    'item' => $item,
                    'operator' => 'CONTAINS',
                    'object' => $text,
                    'negate' => false,
                ]],
                'sortCode' => ['type' => $sort, 'id' => 0, 'ascending' => $ascending],
                'archStyle' => 'SHOWGROUPED',
                'masterChild' => 'MCALL',
                'langID' => $languageId,
                'quick' => false,
            ],
        ];

        $counts = $this->client->decode(
            $this->client->request('POST', self::PATH, [RequestOptions::JSON => $payload])
        );

        /** @var array<string, mixed> $counts */
        return $counts;
    }

    /** Cavok sends counters sometimes as int, sometimes as numeric string. */
    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }
}
