<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Config;

use Modules\Core\Config\ModuleManifest;

/**
 * Manifest of the CaparrellaImport module (modules/CaparrellaImport/CLAUDE.md, D-56-01): a
 * development-only tool that copies the old Reskyt site of the school (www.iescaparrella.cat)
 * into Pages, News, Files and Menus with two console commands, `caparrella:fetch` and
 * `caparrella:import`. The content is then moved to the production server with a backup; this
 * module never runs there (`$developmentOnly`, and the commands refuse outside development).
 */
final class Module extends ModuleManifest
{
    public string $name        = 'CaparrellaImport';
    public string $version     = '0.1.0';
    public string $icon        = 'bi bi-cloud-download';
    public string $description = 'CaparrellaImport.module.description';
    public string $author      = 'kpskeletor';
    public bool $enabledByDefault = false;
    public bool $developmentOnly  = true;
    /**
     * Only what the commands always use. The modules that receive the content are not required, so
     * a development tool never stops them from being disabled or uninstalled: `caparrella:import`
     * refuses without Pages and News (`Importer::NEEDS`) and skips the galleries without Files and
     * the menu without Menus.
     */
    public array $requires     = ['Core' => '^1.0', 'Auth' => '^0.2'];

    /** No screens: the module only has console commands. */
    public array $resources = [];

    public array $defaultGrants = [];

    public array $menu = [];

    /**
     * Nothing beyond its table: the imported content lives in the folders of Pages, News and Files,
     * which those modules back up.
     */
    public array $backup = [];

    public array $api = [];

    /** Nothing is shown from the old site: every image and file is copied into Storage. */
    public array $csp = [];

    /** The old site and its CDN, called by `caparrella:fetch` through the OutboundClient. */
    public array $outboundHosts = ['www.iescaparrella.cat', 'cdn.reskyt.com'];
}
