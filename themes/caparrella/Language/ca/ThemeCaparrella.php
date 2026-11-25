<?php

declare(strict_types=1);

return [
    'name'      => 'Caparrella',
    'menu'      => 'menú',
    'closeMenu' => 'Tanca el menú',
    'topbar'    => [
        'label'   => 'Contacte i xarxes socials',
        'contact' => 'Contacta’ns',
        'social'  => 'Xarxes socials',
    ],
    'options' => [
        'topbarText'     => 'Text de la barra superior',
        'topbarTextHelp' => 'Línies separades per «|»: una adreça de correu es mostra destacada i enllaçada, i una línia «Tel: …» enllaça el telèfon.',
        'topbarColor'    => 'Color de la barra superior',
    ],
    // Default texts of the options footerContact and topbarText (lines separated by |).
    'defaults' => [
        'footerContact' => 'Institut Caparrella|Partida Caparrella 98|25192 Lleida|Tel. 973 28 81 80|Tel. 973 980 350|iescaparrella@iescaparrella.cat',
        'topbarText'    => 'Partida Caparrella 98|25192 Lleida|Tel: 973 28 81 80|Tel: 973 980 350|iescaparrella@iescaparrella.cat',
    ],
];
