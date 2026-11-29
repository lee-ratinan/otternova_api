<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * business_internal_notes: the Otternova staff's own notes about a business, on its page of the Admin app
 * (App\Models\BusinessInternalNoteModel). The business never sees them.
 *
 * - note_message: what the staff member wrote.
 * - created_by and created_at: who wrote it and when. Only they may change it afterwards; any staff member reads it.
 * - updated_by and updated_at: the last change, NULL until it is edited; every change is in log_activity with the
 *   message before and after.
 * Depends on business_master and auth_master.
 */
class AddBusinessInternalNotes extends Migration
{
    public function up()
    {
        $mysql  = $this->db->DBDriver === 'MySQLi';
        $fkName = static fn (string $name): string => $mysql ? $name : ''; // SQLite has no named foreign keys
        $this->forge->addField(['id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true]]);
        // public_id is a NanoID (see PublicIdTrait); on MySQL it is ascii_bin, as NanoIDs tell upper from lower case
        $this->forge->addField($mysql
            ? ['public_id CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL']
            : ['public_id' => ['type' => 'CHAR', 'constraint' => 12]]);
        $this->forge->addField([
            'business_id'  => ['type' => 'INT', 'unsigned' => true],
            'note_message' => ['type' => 'TEXT'],
            'created_by'   => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'updated_by'   => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
            // maintained by the database
            'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id', 'uq_business_internal_notes_public_id');
        $this->forge->addKey(['business_id', 'id'], false, false, 'business_internal_notes_business_id');
        $this->forge->addKey('created_by', false, false, 'business_internal_notes_created_by');
        $this->forge->addKey('updated_by', false, false, 'business_internal_notes_updated_by');
        $this->forge->addForeignKey('business_id', 'business_master', 'id', 'CASCADE', 'RESTRICT', $fkName('fk_business_internal_notes_business'));
        $this->forge->addForeignKey('created_by', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fkName('fk_business_internal_notes_created_by'));
        $this->forge->addForeignKey('updated_by', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fkName('fk_business_internal_notes_updated_by'));
        $this->forge->createTable('business_internal_notes', true); // no ENGINE option so the SQLite test database can run this too
    }

    public function down()
    {
        $this->forge->dropTable('business_internal_notes', true);
    }
}
