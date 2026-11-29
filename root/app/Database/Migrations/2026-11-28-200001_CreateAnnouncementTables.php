<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Creates the tables of the announcements Otternova's staff write in the Admin app (App\Models\AnnouncementModel):
 * - announcement: audience M for the marketplace's own pages (otternova_mart's customers), B for the Client app
 *   (the businesses). status D draft, P published, W withdrawn. A published one is shown from starts_at until
 *   ends_at (UTC; null: until it is withdrawn). link_url is the optional "Read more" link at the end of the line.
 * - announcement_translation: the one-line message in each language, en-US being required and shown wherever a
 *   language has none.
 * Depends on auth_master.
 */
class CreateAnnouncementTables extends Migration
{
    public function up()
    {
        $mysql = $this->db->DBDriver === 'MySQLi';
        // SQLite (the test database) names its foreign keys itself
        $fk = static fn (string $name): string => $mysql ? $name : '';

        $this->forge->addField(['id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true]]);
        $this->forge->addField($mysql
            ? ['public_id CHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL']
            : ['public_id' => ['type' => 'CHAR', 'constraint' => 8]]);
        $this->forge->addField([
            'audience'       => ['type' => 'ENUM', 'constraint' => ['M', 'B']],
            'status'         => ['type' => 'ENUM', 'constraint' => ['D', 'P', 'W'], 'default' => 'D'],
            'starts_at'      => ['type' => 'DATETIME'],
            'ends_at'        => ['type' => 'DATETIME', 'null' => true],
            'link_url'       => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'created_by_acc' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'updated_by_acc' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id', 'uq_announcement_public_id');
        $this->forge->addKey(['audience', 'status', 'starts_at'], false, false, 'audience_status_starts_at');
        $this->forge->addForeignKey('created_by_acc', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fk('fk_announcement_created_by'));
        $this->forge->addForeignKey('updated_by_acc', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fk('fk_announcement_updated_by'));
        $this->forge->createTable('announcement', true); // no ENGINE option so the SQLite test database can run this too

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'announcement_id' => ['type' => 'INT', 'unsigned' => true],
            'language_code'   => ['type' => 'VARCHAR', 'constraint' => 16],
            'message'         => ['type' => 'VARCHAR', 'constraint' => 300],
            'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['announcement_id', 'language_code'], 'uq_announcement_translation_language');
        $this->forge->addForeignKey('announcement_id', 'announcement', 'id', 'CASCADE', 'CASCADE', $fk('fk_announcement_translation_announcement'));
        $this->forge->createTable('announcement_translation', true);
    }

    public function down()
    {
        $this->forge->dropTable('announcement_translation', true);
        $this->forge->dropTable('announcement', true);
    }
}
