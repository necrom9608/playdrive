<?php

/*
 * Spellen van Playmix die spelers aan hun PlayDrive-account koppelen (ORBLES, ...).
 * Los van de venue-gamecatalogus (App\Models\Game): dit zijn spellen die iemand bezit.
 *
 *   max_installs  hoeveel pc's tegelijk met één account mogen inloggen
 */
return [
    'orbles' => [
        'name'         => 'ORBLES',
        'max_installs' => 3,
    ],
    'liegebeest' => [
        'name'         => 'LIEGEBEEST',
        'max_installs' => 3,
    ],
];
