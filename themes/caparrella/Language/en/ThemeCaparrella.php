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
        'imageOverlay'      => 'Carousel image overlay',
        'imageOverlayHelp'  => 'None: the photos as they are (a slide with text keeps its section\'s overlay). Soft: only a light gradient where a slide has text (so it can be read). Brand: the photos tinted with the school\'s blue.',
        'imageOverlayNone'  => 'None',
        'imageOverlaySoft'  => 'Soft',
        'imageOverlayBrand' => 'Brand',
        'imageTint'         => 'Card image tint',
        'imageTintHelp'     => 'None: photos and logos in their own colours. Brand: tinted with the school\'s blue until hovered.',
        'imageTintNone'     => 'None',
        'imageTintBrand'    => 'Brand',
    ],
    // Default texts of the options footerContact and topbarText (lines separated by |).
    'defaults' => [
        'footerContact' => 'Institut Caparrella|Partida Caparrella 98|25192 Lleida|Tel. +34 973 28 81 80|Tel. +34 973 980 350|iescaparrella@iescaparrella.cat',
        'topbarText'    => 'Partida Caparrella 98|25192 Lleida|Tel: +34 973 28 81 80|Tel: +34 973 980 350|iescaparrella@iescaparrella.cat',
    ],
];
