<?php

declare(strict_types=1);

/*
 * This file is part of the "fairway/cavok-api" package.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\CavokApi\Endpoint\Asset;

/**
 * The Cavok actions this library uses, by id. These are system defaults an instance may renumber or remove
 * (a user only sees what their group grants), so always resolve via {@see Asset::getActions()} rather than
 * assuming an id is present. Param order in the comments matches the action's declaration and substitution order.
 */
enum CavokAction: string
{
    /** params: destination directory ID, new name, overwrite */
    case MoveFile = '1';

    /** params: destination directory ID, new name, overwrite */
    case CopyFile = '2';

    /** no params */
    case DeleteFile = '5';

    /** params: new name, overwrite */
    case RenameFile = '9';

    /** no params */
    case DownloadOriginal = '36';

    /** no params */
    case DownloadJpg = '48';
}
