<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

$_EXTKEY = 'cavok_fal';

$EM_CONF[$_EXTKEY] = [
    'title' => 'Cavok (FAL)',
    'description' => 'Cavok Fal - Integrates Cavok Digital Asset Management with TYPO3 and provides direct access to centrally managed assets within the TYPO3 backend.',
    'category' => 'be',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.99.99',
        ],
    ],
    'state' => 'stable',
    'clearCacheOnLoad' => true,
    'author' => 'Team Systems',
    'author_email' => 'support@ecentral.de',
    'author_company' => 'eCentral GmbH',
    'homepage' => 'https://ecentral.de/fairway-dam-typo3',
];
