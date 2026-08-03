<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Exception;

/**
 * The request never produced a usable response: network failure, timeout, or an HTTP error status.
 * Cavok also reports business errors (wrong password, invalid parameter) as HTTP 500, so a rejected-but-reachable call lands here too — {@see CavokApiException::getCavokError()} carries the parsed message.
 */
final class TransportException extends CavokApiException
{
}
