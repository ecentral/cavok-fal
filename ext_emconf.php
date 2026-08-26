<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

$EM_CONF['cavok'] = [
    'title' => 'Cavok DAM FAL',
    'description' => 'Adds Cavok DAM SaaS FAL driver.',
    'category' => 'misc',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.99.99',
        ],
    ],
    'state' => 'beta',
    'clearCacheOnLoad' => true,
    'author' => 'Mohamad Omeirat',
    'author_email' => 'm.omeirat@ecentral.de',
    'author_company' => 'eCentral GmbH',
    'homepage' => 'https://ecentral.de/fairway-dam-typo3',
];
