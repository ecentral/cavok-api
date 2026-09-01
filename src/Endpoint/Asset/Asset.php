<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Endpoint\Asset;

use Fairway\CavokApi\CavokClient;
use Fairway\CavokApi\Exception\CavokApiException;
use Fairway\CavokApi\Exception\NotAuthorizedException;
use Fairway\CavokApi\Exception\TransportException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Stringable;

/**
 * Asset endpoints. Mutations (move/rename/delete) run through Cavok *actions*,
 * not REST verbs; only {@see getActions()} knows which exist per user and
 * asset.
 */
final readonly class Asset
{
    public function __construct(private CavokClient $client)
    {
    }

    /**
     * Get a single asset (schema TreeData).
     *
     * @param string $dataFlag TDBASE is enough for file info; TDALL also pulls
     *                         every metadata variant and the icon
     *
     * @return array<mixed>|null null when the asset does not exist
     */
    public function get(string $assetId, string $dataFlag = 'TDBASE', ?int $languageId = null): ?array
    {
        $languageId ??= $this->client->getOptions()->languageId;
        try {
            $response = $this->client->request('GET', sprintf(
                'asset/%s?dataFlag=%s&langID=%d',
                rawurlencode($assetId),
                rawurlencode($dataFlag),
                $languageId
            ));
        } catch (TransportException $e) {
            if (str_contains($e->getMessage(), 'HTTP 404')) {
                return null;
            }
            throw $e;
        }

        return $this->client->decode($response);
    }

    /** Resolve a filesystem path to an asset id. */
    public function getIdByPath(string $path): ?string
    {
        try {
            $response = $this->client->request('GET', 'asset/idByPath?path=' . rawurlencode($path));
        } catch (TransportException $e) {
            if (str_contains($e->getMessage(), 'HTTP 404')) {
                return null;
            }
            throw $e;
        }

        $id = json_decode((string)$response->getBody(), true);
        return is_int($id) || is_string($id) ? (string)$id : null;
    }

    /**
     * Own metadata of an asset.
     *
     * @return array<mixed>
     */
    public function getOwnMetadata(string $assetId, ?int $languageId = null): array
    {
        $languageId ??= $this->client->getOptions()->languageId;
        return $this->client->decode($this->client->request(
            'GET',
            sprintf('asset/%s/ownmetadata?langID=%d', rawurlencode($assetId), $languageId)
        ));
    }

    /**
     * Decode a metadata payload into a flat map of metaID => "value1,value2".
     *
     * Cavok base64-encodes every value and wraps even single-valued fields in an array.
     *
     * @param array<mixed> $metadata result of {@see getOwnMetadata()}
     * @return array<string, string>
     */
    public function flattenMetadata(array $metadata): array
    {
        $result = [];
        foreach ((array)($metadata['metaData'] ?? []) as $entry) {
            if (!is_array($entry) || !isset($entry['metaID'])) {
                continue;
            }
            $values = [];
            foreach ((array)($entry['metaValue'] ?? []) as $value) {
                $decoded = base64_decode(self::toString($value), true);
                if ($decoded !== false && $decoded !== '') {
                    $values[] = $decoded;
                }
            }
            if ($values !== []) {
                $result[self::toString($entry['metaID'])] = implode(',', $values);
            }
        }
        return $result;
    }

    /**
     * The actions the current user may perform on this asset, each with a ready URL template —
     * the authoritative permission source (~83 exist, a user gets a handful); ask, don't assume.
     *
     * @return array<int, array{actionID: string, name: string, url: string}>
     */
    public function getActions(string $assetId, ?int $languageId = null): array
    {
        $languageId ??= $this->client->getOptions()->languageId;
        $data = $this->client->decode($this->client->request(
            'GET',
            sprintf('asset/%s/actions?langID=%d', rawurlencode($assetId), $languageId)
        ));

        $actions = [];
        foreach ($data as $entry) {
            if (!is_array($entry) || !isset($entry['actionID'], $entry['url'])) {
                continue;
            }
            $actions[] = [
                'actionID' => self::toString($entry['actionID']),
                'name' => self::toString($entry['name'] ?? ''),
                'url' => self::toString($entry['url']),
            ];
        }
        return $actions;
    }

    public function hasAction(string $assetId, CavokAction|string $action, ?int $languageId = null): bool
    {
        $id = $action instanceof CavokAction ? (string)$action->value : $action;
        foreach ($this->getActions($assetId, $languageId) as $available) {
            if ($available['actionID'] === $id) {
                return true;
            }
        }
        return false;
    }

    /**
     * Execute an action on an asset. The URL template from {@see getActions()} carries `[placeholder]`
     * markers substituted positionally (not by name — they are localized labels, not stable keys).
     * Mutating actions apply asynchronously: 200 means accepted, not applied.
     *
     * @param array<int, string> $params positional parameters
     *
     * @throws NotAuthorizedException when the action is not available to this user
     * @throws CavokApiException on transport failures
     */
    public function executeAction(
        string $assetId,
        CavokAction|string $action,
        array $params = [],
        string $logAction = '',
        ?int $languageId = null,
    ): ResponseInterface {
        $id = $action instanceof CavokAction ? (string)$action->value : $action;

        $url = null;
        foreach ($this->getActions($assetId, $languageId) as $available) {
            if ($available['actionID'] === $id) {
                $url = $available['url'];
                break;
            }
        }
        if ($url === null) {
            throw new NotAuthorizedException(sprintf(
                'Action %s is not available for asset %s — the user lacks the permission, '
                . 'or the action does not apply to this asset type.',
                $id,
                $assetId
            ), 1752581200);
        }

        $url = str_replace('[logaction]', rawurlencode($logAction), $url);
        $index = 0;
        $url = (string)preg_replace_callback(
            '/\[[^\]]*\]/',
            static function () use (&$index, $params): string {
                return rawurlencode((string)($params[$index++] ?? ''));
            },
            $url
        );

        // Actions live outside the REST base path (/soap/getfile): absolute URL, session in the query string.
        try {
            $response = $this->client->getHttpClient()->request('GET', $url, [
                'http_errors' => false,
                'allow_redirects' => true,
            ]);
        } catch (GuzzleException $e) {
            throw new TransportException(
                sprintf('Cavok action %s on asset %s failed: %s', $id, $assetId, $e->getMessage()),
                1752581201,
                $e
            );
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw (new TransportException(sprintf(
                'Cavok action %s on asset %s returned HTTP %d.',
                $id,
                $assetId,
                $status
            ), 1752581202))->withCavokError((string)$response->getBody());
        }

        return $response;
    }

    /**
     * Download the original binary.
     *
     * @throws NotAuthorizedException when the user may not download this asset
     */
    public function download(string $assetId, ?int $languageId = null): ResponseInterface
    {
        return $this->executeAction($assetId, CavokAction::DownloadOriginal, [], 'typo3-fal', $languageId);
    }

    public function rename(string $assetId, string $newName, bool $overwrite = false): void
    {
        $this->executeAction($assetId, CavokAction::RenameFile, [$newName, $overwrite ? '1' : '0'], 'typo3-fal');
    }

    /**
     * Move an asset into another directory.
     *
     * @param string $newName empty keeps the current name
     */
    public function move(string $assetId, string $targetDirId, string $newName = '', bool $overwrite = false): void
    {
        $this->executeAction(
            $assetId,
            CavokAction::MoveFile,
            [$targetDirId, $newName, $overwrite ? '1' : '0'],
            'typo3-fal'
        );
    }

    public function delete(string $assetId): void
    {
        $this->executeAction($assetId, CavokAction::DeleteFile, [], 'typo3-fal');
    }

    private static function toString(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_scalar($value) || $value instanceof Stringable) {
            return (string)$value;
        }

        return '';
    }
}
