<?php

declare(strict_types=1);

return [
    'frontend' => [
        'werkraum/abuseip' => [
            'target' => \Werkraum\Abuseip\Middleware\Abuseip::class,
            // Needs the normalized params for the client address behind a
            // reverse proxy, and has to answer before anything else in the
            // frontend stack does work for the request.
            'after' => [
                'typo3/cms-core/normalized-params-attribute',
            ],
            'before' => [
                'typo3/cms-frontend/site',
                'typo3/cms-frontend/eid',
            ],
        ],
    ],
];
