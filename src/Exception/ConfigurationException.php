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
 * The client was handed unusable options — missing API URL, empty credentials,
 * or a password method this build cannot satisfy.
 */
final class ConfigurationException extends CavokApiException
{
}
