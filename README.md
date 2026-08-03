# fairway/cavok-api

Standalone PHP client library for the [Cavok](https://www.cavok.pro/) DAM
(Peak-14) REST API. Framework-agnostic — it only depends on Guzzle and PSR
interfaces, so it can be reused outside TYPO3.

- Composer: `fairway/cavok-api`
- Namespace: `Fairway\CavokApi\` (PSR-4, `src/`)

It is the Cavok counterpart of `fairway/canto-saas-api`, and is consumed by the
`fairway/cavok` FAL extension (basic) and `fairway/cavok-premium`.

## Usage

```php
use Fairway\CavokApi\CavokClient;
use Fairway\CavokApi\CavokClientOptions;

$client = new CavokClient(new CavokClientOptions(
    apiUrl:   'https://demo.cavok.pro/rest/',
    username: 'ecentral',
    password: 'secret',       // md5-hashed automatically before sending
    languageId: 1,
));

if ($client->authorize()) {
    $metadata = $client->asset()->getOwnMetadata('12345');
    $flat = $client->asset()->flattenMetadata($metadata);
}
```

## Status

Implemented: session authentication and asset metadata retrieval (the endpoints
known from the legacy `cavok_image_import` extension). Listing, binary
download, search and write endpoints (upload / rename / delete) are stubbed and
will be added once the full Cavok API surface is available.
