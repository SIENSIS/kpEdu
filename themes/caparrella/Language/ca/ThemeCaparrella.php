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
        'imageOverlay'      => 'Capa sobre les imatges del carrusel',
        'imageOverlayHelp'  => "Per als carrusels amb «Color sobre la imatge» «Segons el tema» (una secció amb un altre valor fa servir el seu). Cap: les fotos tal com són (una diapositiva amb text manté una ombra suau sota el text). Suau: només un degradat lleuger on la diapositiva té text (per llegir-lo bé). Marca: les fotos tenyides amb el blau de l'escola.",
        'imageOverlayNone'  => 'Cap',
        'imageOverlaySoft'  => 'Suau',
        'imageOverlayBrand' => 'Marca',
        'imageTint'         => 'To de les imatges de les targetes',
        'imageTintHelp'     => 'Cap: les fotos i els logotips amb els seus colors. Marca: tenyits amb el blau de l\'escola fins que hi passes per sobre.',
        'imageTintNone'     => 'Cap',
        'imageTintBrand'    => 'Marca',
    ],
    // Default texts of the options footerContact and topbarText (lines separated by |).
    'defaults' => [
        'footerContact' => 'Institut Caparrella|Partida Caparrella 98|25192 Lleida|Tel. 973 28 81 80|Tel. 973 980 350|iescaparrella@iescaparrella.cat',
        'topbarText'    => 'Partida Caparrella 98|25192 Lleida|Tel: 973 28 81 80|Tel: 973 980 350|iescaparrella@iescaparrella.cat',
    ],
];
