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
        'imageOverlay'      => 'Capa sobre las imágenes del carrusel',
        'imageOverlayHelp'  => 'Para los carruseles con «Color sobre la imagen» «Según el tema» (una sección con otro valor usa el suyo). Ninguna: las fotos tal como son (una diapositiva con texto mantiene una sombra suave bajo el texto). Suave: solo un degradado ligero donde la diapositiva tiene texto (para leerlo bien). Marca: las fotos teñidas con el azul de la escuela.',
        'imageOverlayNone'  => 'Ninguna',
        'imageOverlaySoft'  => 'Suave',
        'imageOverlayBrand' => 'Marca',
        'imageTint'         => 'Tono de las imágenes de las tarjetas',
        'imageTintHelp'     => 'Ninguno: las fotos y los logotipos con sus colores. Marca: teñidos con el azul de la escuela hasta pasar por encima.',
        'imageTintNone'     => 'Ninguno',
        'imageTintBrand'    => 'Marca',
    ],
    // Default texts of the options footerContact and topbarText (lines separated by |).
    'defaults' => [
        'footerContact' => 'Institut Caparrella|Partida Caparrella 98|25192 Lleida|Tel. 973 28 81 80|Tel. 973 980 350|iescaparrella@iescaparrella.cat',
        'topbarText'    => 'Partida Caparrella 98|25192 Lleida|Tel: 973 28 81 80|Tel: 973 980 350|iescaparrella@iescaparrella.cat',
    ],
];
