<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * When the account's password last changed (unix seconds), so App\Filters\JwtAuth refuses tokens issued before it:
 * a reset or change signs out every older session. password_changed_jti is the one token kept: the session that
 * changed its own password. NULL in both is no change since these columns were added.
 * Depends on auth_master.
 */
class AddPasswordChangedAt extends Migration
{
    public function up()
    {
        $this->forge->addColumn('auth_master', [
            'password_changed_at'  => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'password_expiry'],
            'password_changed_jti' => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true, 'after' => 'password_changed_at'],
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
            $this->forge->dropColumn('auth_master', ['password_changed_at', 'password_changed_jti']);
        } finally {
            if ($sqlite) {
                $this->db->query('PRAGMA legacy_alter_table = OFF');
            }
        }
    }
}
