# Fairway Cavok PHP SDK

PHP client library for the [Cavok](https://www.cavok.pro/) DAM (Peak-14) REST
API. Framework-agnostic — it depends on Guzzle and the PSR interfaces only, so
it can be used outside TYPO3 as well.

It is consumed by the TYPO3 extensions `fairway/cavok-fal` (basic) and
`fairway/cavok-premium`.

---

## Installation

```bash
composer require fairway/cavok-api
```

Requires PHP 8.2 or later. The namespace is `Fairway\CavokApi\` (PSR-4, `src/`).

---

## Getting Started

```php
use Fairway\CavokApi\CavokClient;
use Fairway\CavokApi\CavokClientOptions;
use Fairway\CavokApi\Exception\NotAuthorizedException;

$client = new CavokClient(new CavokClientOptions(
    apiUrl:   'https://your-instance.cavok.pro/rest/',
    username: 'api-user',
    password: 'api-password',
));

try {
    $client->authorize();
} catch (NotAuthorizedException $e) {
    // Wrong user name or password, see $e->getCavokErrorCode()
}
```

The password is encoded the way the instance demands, which the client reads
from `GET /passwordInfo` before logging in. The session id is kept on the
client and can be stored and restored with `getSessionId()` and
`setSessionId()`.

---

## Examples

### Assets

```php
$asset = $client->asset()->get('12345');
$assetId = $client->asset()->getIdByPath('/Images/Products/shoe.jpg');

$metadata = $client->asset()->getOwnMetadata('12345');
$flat = $client->asset()->flattenMetadata($metadata);
```

### Directories

```php
use Fairway\CavokApi\Endpoint\Directory\Directory;

$children = $client->directory()->getSubDirectories(Directory::ROOT_ID);
$directoryId = $client->directory()->getIdByPath('/Images/Products');
```

### Search

```php
$page = $client->search()->inDirectory('2406', page: 1, pageSize: 50);
$hits = $client->search()->byText('shoe', page: 1, pageSize: 50);
```

### Download

```php
use Fairway\CavokApi\Endpoint\Asset\CavokAction;

$response = $client->asset()->download('12345');
$original = $client->asset()->executeAction('12345', CavokAction::DownloadOriginal);
```

Downloads and thumbnails are served from the instance's `/soap/` endpoint, not
from the REST base path. The client takes care of that.

### Write operations

```php
$client->asset()->rename('12345', 'new-name.jpg');
$client->asset()->move('12345', '2406');
$client->asset()->delete('12345');

$client->directory()->createSubDirectory('2406', 'New folder');
$client->directory()->delete('2410');
```

---

## Error handling

All errors are raised as exceptions below `Fairway\CavokApi\Exception`:
`NotAuthorizedException` for a rejected login, `TransportException` for network
errors, `InvalidResponseException` for an unreadable answer and
`ConfigurationException` for an incomplete configuration. Cavok reports its own
errors as HTTP 500, so `getCavokErrorCode()` and `getCavokErrorMessage()` carry
the parsed reason.
