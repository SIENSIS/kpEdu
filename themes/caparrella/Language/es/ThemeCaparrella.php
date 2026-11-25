<?php

declare(strict_types=1);

return [
    'name'      => 'Caparrella',
    'menu'      => 'menú',
    'closeMenu' => 'Cerrar el menú',
    'topbar'    => [
        'label'   => 'Contacto y redes sociales',
        'contact' => 'Contáctanos',
        'social'  => 'Redes sociales',
    ],
    'options' => [
        'topbarText'     => 'Texto de la barra superior',
        'topbarTextHelp' => 'Líneas separadas por «|»: una dirección de correo se muestra destacada y enlazada, y una línea «Tel: …» enlaza el teléfono.',
        'topbarColor'    => 'Color de la barra superior',
    ],
    // Default texts of the options footerContact and topbarText (lines separated by |).
    'defaults' => [
        'footerContact' => 'Institut Caparrella|Partida Caparrella 98|25192 Lleida|Tel. 973 28 81 80|Tel. 973 980 350|iescaparrella@iescaparrella.cat',
        'topbarText'    => 'Partida Caparrella 98|25192 Lleida|Tel: 973 28 81 80|Tel: 973 980 350|iescaparrella@iescaparrella.cat',
    ],
];
