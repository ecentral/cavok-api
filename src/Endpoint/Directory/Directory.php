<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Endpoint\Directory;

use Fairway\CavokApi\CavokClient;
use Fairway\CavokApi\Exception\CavokApiException;
use Fairway\CavokApi\Exception\TransportException;

/**
 * Directory endpoints. Write calls return before the change is visible — Cavok
 * answers 200 and applies asynchronously (~0.1–1.5s); never resolve a created
 * directory by listing its parent right after {@see createSubDirectory()}.
 */
final readonly class Directory
{
    /** Passing 0 as the parent yields the root directories. */
    public const ROOT_ID = 0;

    public function __construct(private CavokClient $client)
    {
    }

    /**
     * Get a single directory (schema TreeDir).
     *
     * @return array<mixed>|null null when the directory does not exist
     */
    public function get(string $dirId, ?int $languageId = null): ?array
    {
        $languageId ??= $this->client->getOptions()->languageId;
        try {
            $response = $this->client->request(
                'GET',
                sprintf('dir/%s?langID=%d', rawurlencode($dirId), $languageId)
            );
        } catch (TransportException $e) {
            $this->rethrowUnlessNotFound($e);
            return null;
        }

        return $this->client->decode($response);
    }

    /**
     * List the subdirectories of a directory.
     *
     * @return array<int, array<mixed>> list of TreeDir
     */
    public function getSubDirectories(string|int $dirId = self::ROOT_ID, ?int $languageId = null): array
    {
        $languageId ??= $this->client->getOptions()->languageId;
        try {
            $response = $this->client->request(
                'GET',
                sprintf('dir/%s/dirs?langID=%d', rawurlencode((string)$dirId), $languageId)
            );
        } catch (TransportException $e) {
            $this->rethrowUnlessNotFound($e);
            return [];
        }

        /** @var array<int, array<mixed>> $data */
        $data = $this->client->decode($response);
        return $data;
    }

    /**
     * Resolve a filesystem path to a directory id.
     *
     * @return string|null null when the path does not resolve
     */
    public function getIdByPath(string $path): ?string
    {
        try {
            $response = $this->client->request('GET', 'dir/idByPath?path=' . rawurlencode($path));
        } catch (TransportException $e) {
            $this->rethrowUnlessNotFound($e);
            return null;
        }

        $id = json_decode((string)$response->getBody(), true);
        return is_int($id) || is_string($id) ? (string)$id : null;
    }

    /** Create a subdirectory. Cavok returns no id and the directory is not immediately listable — poll if you need the id. */
    public function createSubDirectory(string $parentDirId, string $name): void
    {
        $this->client->request(
            'PUT',
            sprintf('dir/%s/dir?name=%s', rawurlencode($parentDirId), rawurlencode($name))
        );
    }

    public function delete(string $dirId): void
    {
        $this->client->request('DELETE', 'dir/' . rawurlencode($dirId));
    }

    /**
     * Own metadata of a directory.
     *
     * @return array<mixed>
     */
    public function getOwnMetadata(string $dirId, ?int $languageId = null): array
    {
        $languageId ??= $this->client->getOptions()->languageId;
        return $this->client->decode($this->client->request(
            'GET',
            sprintf('dir/%s/ownmetadata?langID=%d', rawurlencode($dirId), $languageId)
        ));
    }

    /**
     * A 404 is an expected outcome (the FAL driver probes for existence constantly) and stays swallowed; any other failure keeps travelling.
     *
     * @throws CavokApiException
     */
    private function rethrowUnlessNotFound(TransportException $e): void
    {
        if (!str_contains($e->getMessage(), 'HTTP 404')) {
            throw $e;
        }
    }
}
