<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The business's slogan in each of its website languages (business_website_language): a short line under the business
 * name in the footer of its pages. NULL is no slogan.
 * Depends on business_website_language.
 */
class AddWebsiteSlogan extends Migration
{
    public function up()
    {
        $this->forge->addColumn('business_website_language', [
            'business_slogan' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true, 'after' => 'hero_paragraph'],
        ]);
    }

    public function down()
    {
        // SQLite (the test database) drops a column by rebuilding the table; the legacy rename keeps the other tables'
        // foreign keys pointing at it (see AddWebsiteTerms)
        $sqlite = $this->db->DBDriver === 'SQLite3';
        if ($sqlite) {
            $this->db->query('PRAGMA legacy_alter_table = ON');
        }
        try {
            $this->forge->dropColumn('business_website_language', 'business_slogan');
        } finally {
            if ($sqlite) {
                $this->db->query('PRAGMA legacy_alter_table = OFF');
            }
        }
    }
}
