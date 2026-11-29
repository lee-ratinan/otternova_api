<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Creates business_shipping_area: where a home delivery method (method_type H) delivers to.
 * - A method with no rows delivers anywhere in the business's country (business_master.country_code).
 * - With rows, it delivers only to them: country_code with subdivision_code, a province of listSupportedSubdivisions();
 *   or country_code with subdivision_code NULL, that whole country.
 * - For now only the business's own country is allowed (the model checks it), so rows are provinces of it; a country
 *   abroad, whole or by province, is how worldwide delivery is to be added, with no change to this table.
 * - A business that charges by region makes a method for each, each with its own areas and business_shipping_rate.
 * There is no unique key over (shipping_method_id, country_code, subdivision_code), as it would let NULLs repeat;
 * the model keeps them unique. Depends on business_shipping_method.
 */
class CreateBusinessShippingAreaTable extends Migration
{
    public function up()
    {
        $mysql  = $this->db->DBDriver === 'MySQLi';
        $fkName = static fn (string $name): string => $mysql ? $name : ''; // SQLite (the test database) has no named foreign keys

        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'shipping_method_id' => ['type' => 'INT', 'unsigned' => true],
            'country_code'       => ['type' => 'CHAR', 'constraint' => 2],
            'subdivision_code'   => ['type' => 'VARCHAR', 'constraint' => 8, 'null' => true], // NULL = the whole country
            'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['shipping_method_id', 'country_code']);
        $this->forge->addForeignKey('shipping_method_id', 'business_shipping_method', 'id', 'CASCADE', 'CASCADE', $fkName('fk_business_shipping_area_method'));
        $this->forge->createTable('business_shipping_area', true);
    }

    public function down()
    {
        $this->forge->dropTable('business_shipping_area', true);
    }
}
