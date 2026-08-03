<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Exception;

/**
 * The requested FAL operation is not available — either the basic driver is read-only (premium not
 * installed) or the Cavok API has no equivalent at all (uploading, copying); the message says which.
 */
final class NotImplementedException extends CavokException
{
}
