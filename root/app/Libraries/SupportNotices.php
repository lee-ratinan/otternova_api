<?php

namespace App\Libraries;

use App\Models\BusinessClientLinkModel;
use App\Models\SupportTicketModel;
use Throwable;

/**
 * The in-app notifications of the support tickets (App\Libraries\Notifier, never email). A notification that fails
 * is logged and left out: the ticket itself is saved already.
 * - the staff's, linking to otternova_admin's /admin/support/view/{public_id}: a new ticket to its departments, a
 *   client's reply to the assignee (the departments while nobody is assigned), an assignment to the assignee, a move
 *   to the new department
 * - the client's, linking to otternova_client's /admin/support/view/{public_id}: a staff reply, and a resolution or
 *   closing, to whoever of the business opened or wrote on the ticket and is still active in it
 * Whoever did it is never notified of it.
 */
class SupportNotices
{
    private const STAFF_URL  = '/admin/support/view/';
    private const CLIENT_URL = '/admin/support/view/';

    private Notifier $notifier;
    private SupportTicketModel $tickets;

    public function __construct(?Notifier $notifier = null, ?SupportTicketModel $tickets = null)
    {
        $this->notifier = $notifier ?? new Notifier();
        $this->tickets  = $tickets ?? model(SupportTicketModel::class);
    }

    /**
     * @param array $ticket   id, public_id, business_id, category, department_code, subject
     * @param int   $actorId
     */
    public function opened(array $ticket, int $actorId): void
    {
        $this->safely(fn () => $this->notifier->toDepartments($this->tickets->departmentsOf($ticket), Notifier::SUPPORT_OPENED,
            $this->params($ticket), self::STAFF_URL . $ticket['public_id'], $this->subject($ticket), $actorId));
    }

    /**
     * @param array $ticket With assigned_to (null when nobody)
     * @param int   $actorId
     */
    public function clientReplied(array $ticket, ?int $assignedTo, int $actorId): void
    {
        $this->safely(function () use ($ticket, $assignedTo, $actorId) {
            $params = $this->params($ticket);
            $url    = self::STAFF_URL . $ticket['public_id'];

            return $assignedTo !== null
                ? $this->notifier->toAccount($assignedTo, Notifier::SUPPORT_CLIENT_REPLIED, $params, $url, $this->subject($ticket), null, $actorId)
                : $this->notifier->toDepartments($this->tickets->departmentsOf($ticket), Notifier::SUPPORT_CLIENT_REPLIED, $params, $url,
                    $this->subject($ticket), $actorId);
        });
    }

    public function assigned(array $ticket, int $assigneeId, int $actorId): void
    {
        $this->safely(fn () => $this->notifier->toAccount($assigneeId, Notifier::SUPPORT_ASSIGNED, $this->params($ticket),
            self::STAFF_URL . $ticket['public_id'], $this->subject($ticket), null, $actorId));
    }

    public function transferred(array $ticket, string $department, int $actorId): void
    {
        $this->safely(fn () => $this->notifier->toDepartments([$department], Notifier::SUPPORT_TRANSFERRED, $this->params($ticket),
            self::STAFF_URL . $ticket['public_id'], $this->subject($ticket), $actorId));
    }

    /**
     * A staff reply, or a resolution or closing without one
     * @param array  $ticket
     * @param string $eventType Notifier::SUPPORT_REPLIED or SUPPORT_RESOLVED
     * @param int    $actorId
     */
    public function toClient(array $ticket, string $eventType, int $actorId): void
    {
        $this->safely(function () use ($ticket, $eventType, $actorId) {
            $people = $this->activeIn((int) $ticket['business_id'], $this->tickets->clientParticipants($ticket));
            $sent   = 0;
            foreach ($people as $authId) {
                $sent += $this->notifier->toAccount($authId, $eventType, $this->params($ticket, false), self::CLIENT_URL . $ticket['public_id'],
                    $this->subject($ticket), (int) $ticket['business_id'], $actorId);
            }

            return $sent;
        });
    }

    /**
     * @param int       $businessId
     * @param list<int> $authIds
     * @return list<int> Those still active in the business, with an active account
     */
    private function activeIn(int $businessId, array $authIds): array
    {
        if ($authIds === []) {
            return [];
        }
        $rows = db_connect()->table('business_client_link l')
            ->select('c.auth_id')
            ->join('client_master c', 'c.id = l.client_id', 'inner')
            ->join('auth_master a', 'a.id = c.auth_id', 'inner')
            ->where('l.business_id', $businessId)
            ->where('l.client_status', BusinessClientLinkModel::STATUS_ACTIVE)
            ->where('a.account_status', 'A')
            ->whereIn('c.auth_id', $authIds)
            ->get()->getResultArray();

        return array_map('intval', array_column($rows, 'auth_id'));
    }

    private function params(array $ticket, bool $withBusiness = true): array
    {
        $params = ['reference' => SupportTicketModel::reference((int) $ticket['id']), 'subject' => (string) $ticket['subject']];
        if ($withBusiness) {
            $params['business'] = (string) ($ticket['business_name'] ?? db_connect()->table('business_master')->select('business_name')
                ->where('id', $ticket['business_id'])->get()->getRowArray()['business_name'] ?? '');
        }

        return $params;
    }

    private function subject(array $ticket): array
    {
        return [SupportTicketModel::TABLE, (int) $ticket['id']];
    }

    private function safely(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            log_message('error', 'support notification: {message}', ['message' => $e->getMessage()]);
        }
    }
}
