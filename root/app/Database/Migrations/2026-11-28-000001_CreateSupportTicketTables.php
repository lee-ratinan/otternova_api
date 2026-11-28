<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Creates the tables of the support tickets the people of a business open in otternova_client and Otternova's staff
 * answer in otternova_admin (App\Models\SupportTicketModel):
 * - support_ticket: one row per ticket, always of a business (business_id NOT NULL): only a signed-in client opens
 *   one, never the public contact form or the mart. opened_by is the auth_master.id of who opened it.
 *   - category: Config\SupportTicket::$categories (B billing, A account, O orders and payments, M mart and website,
 *     T technical, Q moderation appeal, F feature request, X other); priority L, N, H, U (low, normal, high, urgent).
 *   - ticket_status: N (new: no staff reply yet), O (open: with the staff), W (waiting on the client), R (resolved:
 *     a reply from the client opens it again), C (closed: read-only).
 *   - department_code: null while the ticket goes to its category's departments (Config\SupportTicket::$routing);
 *     the one department a staff member moved it to otherwise. assigned_to: the staff member handling it.
 *   - response_due_at: when the first staff reply is due (Config\SupportTicket::$responseTargetHours); for the staff
 *     only, never sent to the client. first_response_at/by/seconds are set by the first staff reply and kept.
 *   - resolved_at/by: the latest resolution, cleared when it is opened again; closed_at likewise.
 *   - last_client_at, last_staff_at: the latest message of either side, for the lists.
 * - support_ticket_event: the timeline of a ticket, oldest first. event_type M is a message of the business's people,
 *   R a staff reply the client sees, N a staff note the client never sees, S a change of status, A of assignee
 *   (from_value, to_value: auth_master public_ids), P of priority, D a move to another department (department codes).
 *   auth_id is who; the client sees M, R and S only.
 * public_id is a NanoID (see PublicIdTrait); on MySQL it is ascii_bin, as NanoIDs tell upper from lower case.
 * Depends on business_master and auth_master.
 */
class CreateSupportTicketTables extends Migration
{
    private const STATUSES   = ['N', 'O', 'W', 'R', 'C'];
    private const CATEGORIES = ['B', 'A', 'O', 'M', 'T', 'Q', 'F', 'X'];

    public function up()
    {
        $mysql    = $this->db->DBDriver === 'MySQLi';
        $fkName   = static fn (string $name): string => $mysql ? $name : ''; // SQLite has no named foreign keys
        $publicId = $mysql
            ? ['public_id CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL']
            : ['public_id' => ['type' => 'CHAR', 'constraint' => 12]];

        $this->forge->addField(['id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true]]);
        $this->forge->addField($publicId);
        $this->forge->addField([
            'business_id'            => ['type' => 'INT', 'unsigned' => true],
            'opened_by'              => ['type' => 'INT', 'unsigned' => true],
            'subject'                => ['type' => 'VARCHAR', 'constraint' => 200],
            'category'               => ['type' => 'ENUM', 'constraint' => self::CATEGORIES],
            'priority'               => ['type' => 'ENUM', 'constraint' => ['L', 'N', 'H', 'U'], 'default' => 'N'],
            'ticket_status'          => ['type' => 'ENUM', 'constraint' => self::STATUSES, 'default' => 'N'],
            'department_code'        => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
            'assigned_to'            => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'locale'                 => ['type' => 'VARCHAR', 'constraint' => 10], // one of Config\App::$supportedLocales
            'response_due_at'        => ['type' => 'DATETIME'],
            'first_response_at'      => ['type' => 'DATETIME', 'null' => true],
            'first_response_by'      => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'first_response_seconds' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'resolved_at'            => ['type' => 'DATETIME', 'null' => true],
            'resolved_by'            => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'closed_at'              => ['type' => 'DATETIME', 'null' => true],
            'last_client_at'         => ['type' => 'DATETIME', 'null' => true],
            'last_staff_at'          => ['type' => 'DATETIME', 'null' => true],
            // maintained by the database (and the model, as SQLite has no ON UPDATE)
            'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP' . ($mysql ? ' ON UPDATE CURRENT_TIMESTAMP' : ''),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id', 'uq_support_ticket_public_id');
        $this->forge->addKey(['business_id', 'ticket_status', 'id'], false, false, 'support_ticket_business_status');
        $this->forge->addKey(['ticket_status', 'response_due_at'], false, false, 'support_ticket_status_due');
        $this->forge->addKey(['assigned_to', 'ticket_status'], false, false, 'support_ticket_assigned_to');
        $this->forge->addKey(['category', 'department_code'], false, false, 'support_ticket_routing');
        $this->forge->addKey('opened_by', false, false, 'support_ticket_opened_by');
        $this->forge->addForeignKey('business_id', 'business_master', 'id', 'CASCADE', 'RESTRICT', $fkName('fk_support_ticket_business'));
        $this->forge->addForeignKey('opened_by', 'auth_master', 'id', 'CASCADE', 'RESTRICT', $fkName('fk_support_ticket_opened_by'));
        $this->forge->addForeignKey('assigned_to', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fkName('fk_support_ticket_assigned_to'));
        $this->forge->addForeignKey('first_response_by', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fkName('fk_support_ticket_first_response_by'));
        $this->forge->addForeignKey('resolved_by', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fkName('fk_support_ticket_resolved_by'));
        $this->forge->createTable('support_ticket', true); // no ENGINE option so the SQLite test database can run this too

        $this->forge->addField(['id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true]]);
        $this->forge->addField($publicId);
        $this->forge->addField([
            'ticket_id'   => ['type' => 'INT', 'unsigned' => true],
            'business_id' => ['type' => 'INT', 'unsigned' => true], // the ticket's, so every client query can stay within the business
            'event_type'  => ['type' => 'ENUM', 'constraint' => ['M', 'R', 'N', 'S', 'A', 'P', 'D']],
            'event_text'  => ['type' => 'TEXT', 'null' => true],
            'from_value'  => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'to_value'    => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'auth_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id', 'uq_support_ticket_event_public_id');
        $this->forge->addKey(['ticket_id', 'id'], false, false, 'support_ticket_event_ticket');
        $this->forge->addKey('business_id', false, false, 'support_ticket_event_business');
        $this->forge->addKey('auth_id', false, false, 'support_ticket_event_auth');
        $this->forge->addForeignKey('ticket_id', 'support_ticket', 'id', 'CASCADE', 'CASCADE', $fkName('fk_support_ticket_event_ticket'));
        $this->forge->addForeignKey('business_id', 'business_master', 'id', 'CASCADE', 'RESTRICT', $fkName('fk_support_ticket_event_business'));
        $this->forge->addForeignKey('auth_id', 'auth_master', 'id', 'CASCADE', 'SET NULL', $fkName('fk_support_ticket_event_auth'));
        $this->forge->createTable('support_ticket_event', true);
    }

    public function down()
    {
        $this->forge->dropTable('support_ticket_event', true);
        $this->forge->dropTable('support_ticket', true);
    }
}
