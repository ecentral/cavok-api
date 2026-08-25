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
 * A response arrived but could not be understood — malformed JSON, or a
 * payload that does not match what the endpoint promises.
 */
final class InvalidResponseException extends CavokApiException
{
}
