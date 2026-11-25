<?php

declare(strict_types=1);

return [
    'name'      => 'Caparrella',
    'menu'      => 'menu',
    'closeMenu' => 'Close the menu',
    'topbar'    => [
        'label'   => 'Contact and social networks',
        'contact' => 'Contact us',
        'social'  => 'Social networks',
    ],
    'options' => [
        'topbarText'     => 'Top bar text',
        'topbarTextHelp' => 'Lines separated by "|": an e-mail address is highlighted and linked, and a "Tel: …" line links the phone.',
        'topbarColor'    => 'Top bar colour',
    ],
    // Default texts of the options footerContact and topbarText (lines separated by |).
    'defaults' => [
        'footerContact' => 'Institut Caparrella|Partida Caparrella 98|25192 Lleida|Tel. +34 973 28 81 80|Tel. +34 973 980 350|iescaparrella@iescaparrella.cat',
        'topbarText'    => 'Partida Caparrella 98|25192 Lleida|Tel: +34 973 28 81 80|Tel: +34 973 980 350|iescaparrella@iescaparrella.cat',
    ],
];
