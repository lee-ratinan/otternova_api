<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Indexes for the counts of App\Libraries\ClientExperienceDashboard, which are across every business, so the
 * business-led indexes the tables had did not serve them and each count read the whole table:
 * - order_master: the cancelled orders (and those owed a refund) and the no-shows of a period
 * - order_payment: the failed payments of a period
 * - artifact_review: the reviews of a period; the pending ones and the low ratings
 * - business_master: the businesses created over a period
 * Depends on order_master, order_payment, artifact_review, business_master.
 */
class AddClientExperienceDashboardIndexes extends Migration
{
    /** table => [index name => columns] */
    private const INDEXES = [
        'order_master'    => [
            'idx_order_master_cancelled_at' => ['cancelled_at'],
            'idx_order_master_no_show_at'   => ['no_show_at'],
        ],
        'order_payment'   => [
            'idx_order_payment_type_status_created' => ['transaction_type', 'transaction_status', 'created_at'],
        ],
        'artifact_review' => [
            'idx_artifact_review_created_at'    => ['created_at'],
            'idx_artifact_review_status_rating' => ['review_status', 'rating'],
        ],
        'business_master' => [
            'idx_business_master_created_at' => ['created_at'],
        ],
    ];

    public function up()
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                $this->forge->addKey($columns, false, false, $name);
            }
            $this->forge->processIndexes($table);
        }
    }

    public function down()
    {
        $mysql = $this->db->DBDriver === 'MySQLi';
        foreach (self::INDEXES as $table => $indexes) {
            foreach (array_keys($indexes) as $name) {
                $this->db->query($mysql ? 'DROP INDEX ' . $name . ' ON ' . $this->db->prefixTable($table) : 'DROP INDEX IF EXISTS ' . $name);
            }
        }
    }
}
