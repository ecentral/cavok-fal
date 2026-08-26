<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Exception;

/** The storage is misconfigured: missing API URL/credentials, unresolvable %env(), or not a Cavok storage. */
final class CavokConfigurationException extends CavokException
{
}
