<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Table `caparrella_import_map`: what `caparrella:import` created for each address of the old
 * site, so that running it again updates instead of duplicating (D-56-01).
 *
 * - `source`: the old absolute URL (a page, a post, a file, a blog section) or a synthetic key
 *   (`menu:<label>`, `gallery:<url>`); `kind`: `page`, `news`, `category`, `file`, `folder`, `menu`,
 *   `menu-item`.
 * - `target_id`: the id of the row created (pages, news, news_categories, stored_files, folders,
 *   menus, menu_items); `target_key`: the stored file key or a path; `new_url`: the new address.
 */
final class CreateCaparrellaImportMap extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'source'     => ['type' => 'VARCHAR', 'constraint' => 500],
            'kind'       => ['type' => 'VARCHAR', 'constraint' => 20],
            'target_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'target_key' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'new_url'    => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'checksum'   => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['kind', 'source']);
        $this->forge->createTable('caparrella_import_map');
    }

    public function down(): void
    {
        $this->forge->dropTable('caparrella_import_map', true);
    }
}
