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
 * Credentials were rejected, the session is missing/expired, or the password
 * method the instance demands cannot be produced.
 */
final class NotAuthorizedException extends CavokApiException
{
}
