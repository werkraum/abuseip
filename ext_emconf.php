<?php

/*
 * This file is part of TYPO3 CMS-based extension "abuseip" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

$EM_CONF[$_EXTKEY] = [
    'title' => 'AbuseIP Blocker',
    'description' => 'Blocks IP addresses with known abuse (AbuseIPDB blocklist) with 403 before TYPO3 resolves the site. IPv4/IPv6 and CIDR white- and blacklists, list update by console command.',
    'category' => 'services',
    'version' => '1.1.1',
    'author' => 'Lukas Niestroj',
    'author_email' => 'lukas.niestroj@werkraum.net',
    'author_company' => 'werkraum.net',
    'state' => 'stable',
    'constraints' => [
        'depends' => [
            'typo3' => '12.4.9-14.4.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
