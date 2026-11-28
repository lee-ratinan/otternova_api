<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Settings of the support tickets (App\Models\SupportTicketModel): the people of a business open them in
 * otternova_client, Otternova's staff answer them in otternova_admin.
 */
class SupportTicket extends BaseConfig
{
    /**
     * Who handles each category, by otternova_department.department_code. The Executive Office (EXE) and Client
     * Experience (CXD) see every ticket anyway; the other departments see their categories' tickets, the tickets moved
     * to them, and the tickets assigned to them. A new ticket notifies its category's departments.
     * B billing and subscription, A account and sign-in, O orders and payments, M mart and website, T technical
     * problem, Q moderation appeal, F feature request, X other (Client Experience passes it on).
     * @var array<string, list<string>>
     */
    public array $routing = [
        'B' => ['FIN'],
        'A' => ['ENG', 'CXD'],
        'O' => ['FIN'],
        'M' => ['CXD'],
        'T' => ['ENG'],
        'Q' => ['CXD'],
        'F' => ['ENG'],
        'X' => ['CXD'],
    ];

    /** The departments that see every ticket */
    public array $seeAllDepartments = ['EXE', 'CXD'];

    /**
     * Hours from opening to the first staff reply, by plan_master.plan_code, with 'default' for any plan not listed.
     * It sets support_ticket.response_due_at for the staff's queue; the client is never told it.
     * @var array<string, int>
     */
    public array $responseTargetHours = [
        'default' => 24,
    ];

    /** Field lengths, in characters */
    public int $subjectMaxLength = 200;
    public int $messageMaxLength = 5000;
    public int $noteMaxLength    = 5000;

    /**
     * The target in hours for a business on $planCode
     * @param string $planCode
     * @return int
     */
    public function responseTargetFor(string $planCode): int
    {
        return max(1, (int) ($this->responseTargetHours[$planCode] ?? $this->responseTargetHours['default'] ?? 24));
    }
}
