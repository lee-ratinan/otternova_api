<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * An index for a business's orders by the customer's email address: the order history the mart's customers ask for
 * (App\Models\MartOrderModel::history() and hasOrdersOf()), which read every order of the business without it.
 * Depends on order_master.
 */
class AddOrderMasterEmailIndex extends Migration
{
    private const INDEX = 'idx_order_master_business_email';

    public function up()
    {
        $this->forge->addKey(['business_id', 'email_address'], false, false, self::INDEX);
        $this->forge->processIndexes('order_master');
    }

    public function down()
    {
        $this->db->query($this->db->DBDriver === 'MySQLi'
            ? 'DROP INDEX ' . self::INDEX . ' ON ' . $this->db->prefixTable('order_master')
            : 'DROP INDEX IF EXISTS ' . self::INDEX);
    }
}
