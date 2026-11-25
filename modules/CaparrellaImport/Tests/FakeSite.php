<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Tests;

use Modules\CaparrellaImport\Fetch\FetchFailed;
use Modules\CaparrellaImport\Fetch\OldUrls;
use Modules\CaparrellaImport\Fetch\SiteClient;

/**
 * A small made-up site with the markup of the old Reskyt site (no real content): a menu with a
 * dropdown, a page of cards, text pages with a child, a list of attachments, two galleries, a test
 * page that is skipped, the news overview with two blog sections, and three posts (one before
 * September). Addresses not listed answer 404.
 */
final class FakeSite implements SiteClient
{
    public const P = OldUrls::BASE . OldUrls::PREFIX;

    public const CDN = 'https://cdn.reskyt.com/3939/';

    /** @var array<string, string> */
    public array $pages = [];

    /** @var list<string> every address requested */
    public array $requested = [];

    public function __construct(string $png, string $jpeg, string $pdf)
    {
        $p   = self::P;
        $cdn = self::CDN;

        $nav = <<<HTML
            <nav class="menu-topbar"><ul><li><a href="tel:973000000">Tel</a></li><li><a href="https://www.facebook.com/example/"><i class="fa fa-facebook-square"></i></a></li></ul></nav>
            <div class="slick-banner"><div class="slick-slider-item"><img data-srcset="{$cdn}institut-caparrella-banner-9-min.png 1w, {$cdn}institut-caparrella-banner-9.png 1281w" src="data:image/png;base64,AAAA" alt="Institut"></div></div>
            <nav class="navbar navbar-full"><ul class="nav navbar-nav">
              <li class="nav-item"><a class="nav-link" href="/ca/educacio/iescaparrella">Inici</a></li>
              <li class="nav-item dropdown"><a class="nav-link dropdown-toggle" href="#">Centre</a>
                <div class="dropdown-menu">
                  <a class="dropdown-item" href="/ca/educacio/iescaparrella/documentacio/200.html">Documentació</a>
                  <a class="dropdown-item" href="/ca/educacio/iescaparrella/estudis/t-100">Estudis</a>
                </div></li>
              <li class="nav-item"><a class="nav-link" href="/ca/educacio/iescaparrella/biblioteca/300.html">Biblioteca</a></li>
              <li class="nav-item"><a class="nav-link" href="https://moodle.example.org/">Moodle</a></li>
            </ul></nav>
            HTML;

        $page = static fn (string $title, string $main): string => "<!DOCTYPE html><html lang=\"ca\"><head><title>{$title}</title></head><body>{$nav}<main class=\"main-layout\">{$main}</main><footer><div class=\"footer-widget\"><ul class=\"nav\"><li class='nav-item widget-title'><a href=\"#\">Institut</a></li><li class='nav-item'><a href=\"#\">Carrer Major 1</a></li><li class='nav-item'><a href=\"https://reskyt.com/ca/educacio/iescaparrella/formulari/t-3764\">Contacta</a></li></ul></div><div class=\"footer-widget\"><ul class=\"nav\"><li class='nav-item widget-title'><a href=\"#\">Biblioteca</a></li><li class='nav-item'><a href=\"/ca/educacio/iescaparrella/biblioteca/300.html\">Normes de la biblioteca</a></li><li class='nav-item'><a href=\"https://saga.example.org/\">SAGA</a></li></ul></div></footer></body></html>";

        // The home page: banners (background images), the newest posts, an embedded tour, logos.
        $this->pages[$p] = $page('IES Caparrella', <<<HTML
            <section class="wrapper-section"><div class="container"><a href="/ca/educacio/iescaparrella/noticies/400.html">Notícies</a></div></section>
            <section class="wrapper-section"><div class="container"><div class="page-header"><h2>Avisos</h2></div><div class="cards row">
              <div class="col"><div class="card card-home"><div class="grid"><figure class="no-effect"><div class="lazyload" style="max-width: 600px;max-height: 164px;background-image: url({$cdn}institut-caparrella-banner-1-190411.jpg)"></div>
                <figcaption><a href="/ca/educacio/iescaparrella/documentacio/200.html"></a></figcaption></figure></div></div></div>
            </div></div></section>
            <section class="wrapper-section"><div class="container"><div class="page-header"><h2>Notícies i sortides</h2></div><div class="cards row"><div class="col"><div class="card card-home">
              <div class="row-centered blog-2"><a href="/ca/educacio/iescaparrella/blog/visita-tecnologica/1003.html">Visita tecnològica</a></div></div></div></div></div></section>
            <section class="wrapper-section"><div class="container"><div class="page-header"><h2>Tour virtual</h2></div><div class="cards row"><div class="col"><div class="card card-home"><div class="card-block"><div class="card-description">
              <iframe src="https://tour.example.org/index.html"></iframe></div></div></div></div></div></div></section>
            <section class="wrapper-section"><div class="container"><div class="cards row">
              <div class="col"><div class="card card-home"><div class="grid"><figure class="no-effect"><div class="lazyload" style="max-width: 70px;max-height: 70px;background-image: url({$cdn}institut-caparrella-logo-1-190717.jpg)"></div>
                <figcaption><a href="/ca/educacio/iescaparrella/biblioteca/300.html"></a></figcaption></figure></div></div></div>
            </div></div></section>
            HTML);

        $this->pages[OldUrls::BASE . '/sitemap.xml'] = '<?xml version="1.0"?><urlset>'
            . "<url><loc>{$p}/documentacio/normes/210.html</loc></url>"
            . '<url><loc>http://iescaparrella.cat/ca/educacio/iescaparrella/galeria/500.html</loc></url>'
            . "<url><loc>{$p}/galeria/501.html</loc></url>"
            . "<url><loc>{$p}/entrada-de-contenido/999.html</loc></url>"
            . "<url><loc>{$p}/blog/una-noticia-antiga/1001.html</loc></url>"
            . '</urlset>';

        // Cards (t-): two tiles, one to a page and one to a PDF; lazy images.
        $this->pages["{$p}/estudis/t-100"] = $page('IES Caparrella', <<<HTML
            <section class="wrapper-section"><div class="container"><div class="page-header"><h2>Estudis del centre</h2></div>
            <div class="cards row row-centered">
              <div class="col"><div class="card card-home"><figure><img class="lazyload" src="data:image/png;base64,AAAA" data-srcset="{$cdn}institut-caparrella-estudis-1-min-190411.png"></figure>
                <a class="card-home-link" href="/ca/educacio/iescaparrella/documentacio/200.html"><div class="card-block"><h4 class="card-title">Documentació</h4></div></a></div></div>
              <div class="col"><div class="card card-home"><a class="card-home-link" href="{$cdn}calendari-1.pdf"><div class="card-block"><h4 class="card-title">Calendari</h4></div></a></div></div>
            </div></div></section>
            HTML);

        // Text page with a child, an inline image, a PDF of /uploads/, a protected e-mail and a script.
        $this->pages["{$p}/documentacio/200.html"] = $page('Documentació estratègica', <<<HTML
            <section class="wrapper-lists"><div class="container lists"><ol class="breadcrumb"><li><a href="/ca/educacio/iescaparrella">INICI</a></li></ol>
            <div class="list-intro"><div class="page-header"><h1 class="title-carta">Documentació estratègica</h1></div>
            <div class="list-top-description"><h2>Projecte</h2><p>Llegiu les <a href="/ca/educacio/iescaparrella/documentacio/normes/210.html">normes</a> i la <a href="/ca/educacio/iescaparrella/biblioteca/300.html">biblioteca</a>.</p>
            <p><img src="{$cdn}institut-caparrella-foto-2-med.jpg" alt="Foto"></p>
            <p><a href="/uploads/3939/files/Projecte%20educatiu.pdf">Projecte educatiu</a> · <a href="/cdn-cgi/l/email-protection#2a434b5d6a4f524b475a464f04494547">correu</a></p>
            <script>alert(1)</script><p onclick="x()">Fi</p></div></div></div></section>
            HTML);

        $this->pages["{$p}/documentacio/normes/210.html"] = $page('Normes', '<section class="wrapper-lists"><div class="list-top-description"><p>Les normes del centre. Vegeu <a href="/ca/educacio/iescaparrella/blog/inici-de-curs/1002.html">l’inici de curs</a>.</p></div></section>');

        // List of attachments (rows).
        $this->pages["{$p}/biblioteca/300.html"] = $page('Biblioteca', <<<HTML
            <section class="wrapper-lists"><div class="container lists"><div class="list-intro-content"><div class="page-header"><h2><button class="familia">Documents</button></h2></div>
            <div class="content-article"><div class="media list-row"><div class="media-left"><a href="{$cdn}institut-caparrella-1-2.pdf"><i class="fa fa-file-pdf-o"></i></a></div>
            <div class="media-body list-row-body"><span class="body-text"><a href="{$cdn}institut-caparrella-1-2.pdf"><h2 class="list-title">Normes de préstec</h2></a>
            <div class="descripcion-article"><div>Quan? Tot el curs</div></div></span></div></div>
            <div class="media list-row"><div class="media-body list-row-body"><span class="body-text"><a href="{$cdn}calendari-1.pdf"><h2 class="list-title">Calendari</h2></a><div class="descripcion-article"></div></span></div></div>
            <div class="media list-row"><div class="media-body list-row-body"><span class="body-text"><a href="/ca/educacio/iescaparrella/documentacio/200.html"><h2 class="list-title">Documentació</h2></a></span></div></div>
            </div></div></div></section>
            HTML);

        foreach (['500' => ['a', 'b'], '501' => ['c']] as $id => $photos) {
            $figures = '';

            foreach ($photos as $photo) {
                $figures .= "<figure class=\"thumb\"><a class=\"thumb-link\" href=\"{$cdn}institut-caparrella-galeria-{$photo}.jpg\"><img src=\"{$cdn}institut-caparrella-galeria-{$photo}-min.jpg\"></a></figure>";
            }

            $intro = (string) $id === '501' ? '<div class="list-top-description"><p>Fotos de la sortida.</p></div>' : '';
            $this->pages["{$p}/galeria/{$id}.html"] = $page('Galeria', "<section class=\"wrapper-lists\"><div class=\"list-intro\"><div class=\"page-header\"><h1 class=\"title-carta\">Galeria</h1></div></div><div class=\"list-intro-content\">{$intro}<div class=\"list-gallery\"><div class=\"gallery-popup\">{$figures}</div></div></div></section>");
        }

        $this->pages["{$p}/entrada-de-contenido/999.html"] = $page('Prova', '<p>Pàgina de prova.</p>');

        // The news overview and the blog sections.
        $this->pages["{$p}/noticies/400.html"] = $page('Notícies', <<<HTML
            <a class="btn" href="/ca/educacio/iescaparrella/blog/section/1052-400/noticies.html">Llegir més notícies sobre&nbsp;Notícies</a>
            <a class="btn" href="/ca/educacio/iescaparrella/blog/section/1325-400/mobility-erasmus.html">Llegir més notícies sobre&nbsp;Mobility - ERASMUS</a>
            HTML);

        $card = static fn (string $slug, string $id, string $title, string $date): string => "<div class=\"news-row\"><a href=\"/ca/educacio/iescaparrella/blog/{$slug}/{$id}.html\"><img src=\"{$cdn}x-min.jpg\"></a>"
            . "<a href=\"/ca/educacio/iescaparrella/blog/{$slug}/{$id}.html\"><h2 class=\"list-title\">{$title}</h2><div class=\"news-published-at\"><time>{$date}</time></div></a></div>";

        $this->pages["{$p}/blog"] = $page('Blog', $card('visita-tecnologica', '1003', 'Visita tecnològica', '19/11/2026')
            . $card('inici-de-curs', '1002', 'Inici de curs', '09/09/2026')
            . $card('una-noticia-antiga', '1001', 'Una notícia antiga', '22/07/2026'));
        $this->pages["{$p}/blog/section/1052-400/noticies.html"] = $page('Notícies', $card('visita-tecnologica', '1003', 'Visita tecnològica', '19/11/2026')
            . $card('una-noticia-antiga', '1001', 'Una notícia antiga', '22/07/2026'));
        $this->pages["{$p}/blog/section/1325-400/mobility-erasmus.html"] = $page('Erasmus', $card('visita-tecnologica', '1003', 'Visita tecnològica', '19/11/2026')
            . $card('inici-de-curs', '1002', 'Inici de curs', '09/09/2026'));

        $post = static fn (string $title, string $date, string $body, array $photos): string => $page($title, '<article><div class="news-body"><div class="news-media"><div id="galeria-fotos-noticies"><div class="gallery-popup">'
            . implode('', array_map(static fn (string $photo): string => "<figure><a class=\"thumb-link\" href=\"{$cdn}institut-caparrella-{$photo}.jpg\"><img src=\"{$cdn}institut-caparrella-{$photo}-min.jpg\"></a></figure>", $photos))
            . "</div></div></div><h1 class=\"news-h1\">{$title}</h1><h2 class=\"news-h2\"></h2><p class=\"news-published-at\">{$date}</p><div class=\"news-description\">{$body}</div></div></article>");

        $this->pages["{$p}/blog/visita-tecnologica/1003.html"] = $post('Visita tecnològica', '19/11/2026', 'L’alumnat va visitar una fàbrica.<br>Vegeu la <a href="/ca/educacio/iescaparrella/biblioteca/300.html">biblioteca</a> (<a href="/educacio/iescaparrella/altra-ruta/300.html">també</a>).', ['101', '102']);
        $this->pages["{$p}/blog/inici-de-curs/1002.html"]       = $post('Inici de curs', '09/09/2026', 'Les classes comencen el 14 de setembre.', []);
        $this->pages["{$p}/blog/una-noticia-antiga/1001.html"]  = $post('Una notícia antiga', '22/07/2026', 'Una notícia del curs passat.', ['100']);

        // Files.
        $this->pages["{$cdn}institut-caparrella-estudis-1-190411.png"] = $png;
        $this->pages["{$cdn}calendari-1.pdf"]                          = $pdf;
        $this->pages["{$cdn}institut-caparrella-banner-1-190411.jpg"] = $jpeg;
        $this->pages["{$cdn}institut-caparrella-logo-1-190717.jpg"]   = $png;
        $this->pages["{$cdn}institut-caparrella-banner-9.png"]         = $png;
        $this->pages["{$cdn}institut-caparrella-foto-2.jpg"]           = $jpeg;
        $this->pages[OldUrls::BASE . '/uploads/3939/files/Projecte%20educatiu.pdf'] = $pdf;
        $this->pages["{$cdn}institut-caparrella-1-2.pdf"]              = $pdf;

        foreach (['a', 'b', 'c'] as $photo) {
            $this->pages["{$cdn}institut-caparrella-galeria-{$photo}.jpg"] = $jpeg;
        }

        foreach (['100', '101', '102'] as $photo) {
            $this->pages["{$cdn}institut-caparrella-{$photo}.jpg"] = $jpeg;
        }
    }

    public function get(string $url): string
    {
        $this->requested[] = $url;
        $url               = str_replace(' ', '%20', $url);

        if (! isset($this->pages[$url])) {
            throw new FetchFailed('HTTP 404');
        }

        return $this->pages[$url];
    }
}
