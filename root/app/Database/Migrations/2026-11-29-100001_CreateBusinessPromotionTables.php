<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Creates the tables of the promotion a business shows on its own mart pages (App\Models\BusinessPromotionModel):
 * - business_promotion: at most one per business (unique business_id), shown from starts_at until ends_at (UTC, both
 *   required, at most BusinessPromotionModel::MAX_DAYS apart). link_url is the optional link at the end of the line.
 *   Once it ends, or the business starts a new one, it is deleted with its images.
 * - business_promotion_translation: per language, the line at the top of the pages (line_text) and the popup image
 *   (image_path, the URL of a 700x500 promotion-image of Config\ImageUpload); either may be null, never both.
 * Depends on business_master and auth_master.
 */
class CreateBusinessPromotionTables extends Migration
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
            'business_id'    => ['type' => 'INT', 'unsigned' => true],
            'starts_at'      => ['type' => 'DATETIME'],
            'ends_at'        => ['type' => 'DATETIME'],
            'link_url'       => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'created_by_acc' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'updated_by_acc' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id', 'uq_business_promotion_public_id');
        $this->forge->addUniqueKey('business_id', 'uq_business_promotion_business'); // one at a time
        $this->forge->addKey('ends_at', false, false, 'business_promotion_ends_at');
        $this->forge->addForeignKey('business_id', 'business_master', 'id', 'CASCADE', 'CASCADE', $fk('fk_business_promotion_business'));
        $this->forge->addForeignKey('created_by_acc', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fk('fk_business_promotion_created_by'));
        $this->forge->addForeignKey('updated_by_acc', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fk('fk_business_promotion_updated_by'));
        $this->forge->createTable('business_promotion', true); // no ENGINE option so the SQLite test database can run this too

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'promotion_id'  => ['type' => 'INT', 'unsigned' => true],
            'language_code' => ['type' => 'VARCHAR', 'constraint' => 16],
            'line_text'     => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'image_path'    => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['promotion_id', 'language_code'], 'uq_business_promotion_translation_language');
        $this->forge->addForeignKey('promotion_id', 'business_promotion', 'id', 'CASCADE', 'CASCADE', $fk('fk_business_promotion_translation_promotion'));
        $this->forge->createTable('business_promotion_translation', true);
    }

    public function down()
    {
        $this->forge->dropTable('business_promotion_translation', true);
        $this->forge->dropTable('business_promotion', true);
    }
}
