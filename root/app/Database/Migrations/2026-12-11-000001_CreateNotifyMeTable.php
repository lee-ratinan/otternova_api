<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Creates the notify_me table (App\Models\NotifyMeModel): one row per email address and purpose, for visitors who asked
 * to be told about something (POST /v1/notify-me). The purposes are listed in Config\NotifyMe::$purposes.
 */
class CreateNotifyMeTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'email_address' => ['type' => 'VARCHAR', 'constraint' => 128], // stored lower-cased
            'purpose'       => ['type' => 'VARCHAR', 'constraint' => 50], // such as 2027-launch
            'locale'        => ['type' => 'VARCHAR', 'constraint' => 10], // the language to write to them in
            'is_notified'   => ['type' => 'ENUM', 'constraint' => ['Y', 'N'], 'default' => 'N'],
            // maintained by the database, not the model
            'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['email_address', 'purpose'], 'uq_notify_me_email_purpose');
        $this->forge->addKey(['purpose', 'is_notified']); // who is still to be notified
        $this->forge->createTable('notify_me', true); // no ENGINE option so the SQLite test database can run this too
    }

    public function down()
    {
        $this->forge->dropTable('notify_me', true);
    }
}
