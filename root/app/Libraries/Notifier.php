<?php

namespace App\Libraries;

use App\Models\BusinessClientLinkModel;
use App\Models\NotificationMasterModel;
use App\Models\StaffMasterModel;
use InvalidArgumentException;

/**
 * Sends in-app notifications: one notification_master row for each recipient. Called inside the caller's
 * transaction, so a change that is rolled back leaves no notification behind. Nothing shown is stored: the title
 * and message are the event's lines of the Notification language file, rendered in the reader's language when read
 * (see present()), and its icon and tone come from EVENTS.
 *
 * Adding an event: a line in EVENTS, its title and message in Language/{en-US,th}/Notification.php, and a call here.
 * A param written "lang:<key>" is itself a line of the Notification file, rendered in the reader's language too
 * ("lang:payment_state.paid"), for what changes with the event but must not be stored in one language.
 */
class Notifier
{
    public const PAYMENT_SLIP_SUBMITTED = 'payment.slip_submitted';
    public const PAYMENT_APPROVED       = 'payment.approved';
    public const PAYMENT_REJECTED       = 'payment.rejected';
    public const ORDER_CANCELLED        = 'order.cancelled';        // to the owners and managers: a refund is due
    public const ORDER_CANCELLED_UNPAID = 'order.cancelled_unpaid'; // to the owners and managers: nothing was paid
    public const ORDER_BOOKED           = 'order.booked';           // to the people booked: a private appointment took their time
    public const ORDER_SEATS_BOOKED     = 'order.seats_booked';     // to the people of a group session: more of its seats are taken
    public const ORDER_PAYMENT_REPORTED = 'order.payment_reported'; // to the store's people: a customer says they paid, to check
    public const ORDER_PLACED           = 'order.placed';           // to the store's people: a mart order with products to get ready
    public const ORDER_RESCHEDULED      = 'order.rescheduled';      // to the people of the old and new time: an appointment moved
    public const ORDER_BOOKING_CANCELLED = 'order.booking_cancelled'; // to the people booked: the appointment or seats are off
    public const ORDER_PAYMENT_FAILED   = 'order.payment_failed';   // to the store's people: a payment did not go through

    public const INVOICE_ISSUED          = 'invoice.issued';          // to the owners: a renewal or top-up invoice to pay
    public const SUBSCRIPTION_SUSPENDED  = 'subscription.suspended';  // to the owners
    public const SUBSCRIPTION_EXPIRING   = 'subscription.expiring';   // to the owners: a suspended one is about to expire
    public const SUBSCRIPTION_CANCELLED  = 'subscription.cancelled';  // to the owners
    public const WITHHOLDING_REQUESTED   = 'withholding.requested';   // to EXE and FIN: a request to review
    public const WITHHOLDING_APPROVED    = 'withholding.approved';    // to the owners
    public const WITHHOLDING_REJECTED    = 'withholding.rejected';    // to the owners
    public const CERTIFICATE_SUBMITTED   = 'certificate.submitted';   // to EXE and FIN: a withholding tax certificate to check
    public const CERTIFICATE_ACCEPTED    = 'certificate.accepted';    // to the owners
    public const CERTIFICATE_REJECTED    = 'certificate.rejected';    // to the owners

    public const INVITATION_ACCEPTED = 'invitation.accepted'; // to the owners: someone invited has joined
    public const REVIEW_SUBMITTED    = 'review.submitted';    // to the owners and managers: a review to approve or hide

    // to the owners and managers: Otternova's moderation of the business, a product or service or a variant (see
    // App\Models\ModerationEventModel::act())
    public const MODERATION_FLAGGED   = 'moderation.flagged';
    public const MODERATION_BLOCKED   = 'moderation.blocked';
    public const MODERATION_UNBLOCKED = 'moderation.unblocked';
    public const MODERATION_REMOVED   = 'moderation.removed';

    public const REPORT_SUBMITTED = 'report.submitted'; // to EXE and CXD: a mart visitor reported a business or its product or service

    // support tickets (SupportTicketModel): the staff's in otternova_admin, the client's in otternova_client
    public const SUPPORT_OPENED         = 'support.opened';         // to the ticket's departments: a new ticket
    public const SUPPORT_CLIENT_REPLIED = 'support.client_replied'; // to the assignee, or the ticket's departments
    public const SUPPORT_ASSIGNED       = 'support.assigned';       // to the staff member it was assigned to
    public const SUPPORT_TRANSFERRED    = 'support.transferred';    // to the department it was moved to
    public const SUPPORT_REPLIED        = 'support.replied';        // to the business's people on the ticket: Otternova replied
    public const SUPPORT_RESOLVED       = 'support.resolved';       // to them: Otternova resolved or closed it

    /**
     * Every event type, with its Bootstrap icon and tone. The tone is info, success, warning or danger, the
     * notification-icon classes of the apps' templates.
     */
    public const EVENTS = [
        self::PAYMENT_SLIP_SUBMITTED => ['icon' => 'bi-cash-coin', 'tone' => 'warning'],
        self::PAYMENT_APPROVED       => ['icon' => 'bi-check-circle', 'tone' => 'success'],
        self::PAYMENT_REJECTED       => ['icon' => 'bi-x-circle', 'tone' => 'danger'],
        self::ORDER_CANCELLED        => ['icon' => 'bi-arrow-counterclockwise', 'tone' => 'warning'],
        self::ORDER_CANCELLED_UNPAID => ['icon' => 'bi-x-octagon', 'tone' => 'info'],
        self::ORDER_BOOKED           => ['icon' => 'bi-calendar-check', 'tone' => 'success'],
        self::ORDER_SEATS_BOOKED     => ['icon' => 'bi-people', 'tone' => 'success'],
        self::ORDER_PAYMENT_REPORTED => ['icon' => 'bi-cash-coin', 'tone' => 'warning'],
        self::ORDER_PLACED           => ['icon' => 'bi-bag-check', 'tone' => 'success'],
        self::ORDER_RESCHEDULED      => ['icon' => 'bi-calendar-event', 'tone' => 'info'],
        self::ORDER_BOOKING_CANCELLED => ['icon' => 'bi-calendar-x', 'tone' => 'warning'],
        self::ORDER_PAYMENT_FAILED   => ['icon' => 'bi-exclamation-triangle', 'tone' => 'danger'],
        self::INVOICE_ISSUED         => ['icon' => 'bi-receipt', 'tone' => 'info'],
        self::SUBSCRIPTION_SUSPENDED => ['icon' => 'bi-pause-circle', 'tone' => 'danger'],
        self::SUBSCRIPTION_EXPIRING  => ['icon' => 'bi-hourglass-split', 'tone' => 'warning'],
        self::SUBSCRIPTION_CANCELLED => ['icon' => 'bi-x-circle', 'tone' => 'info'],
        self::WITHHOLDING_REQUESTED  => ['icon' => 'bi-file-earmark-text', 'tone' => 'warning'],
        self::WITHHOLDING_APPROVED   => ['icon' => 'bi-check-circle', 'tone' => 'success'],
        self::WITHHOLDING_REJECTED   => ['icon' => 'bi-x-circle', 'tone' => 'danger'],
        self::CERTIFICATE_SUBMITTED  => ['icon' => 'bi-file-earmark-check', 'tone' => 'warning'],
        self::CERTIFICATE_ACCEPTED   => ['icon' => 'bi-check-circle', 'tone' => 'success'],
        self::CERTIFICATE_REJECTED   => ['icon' => 'bi-x-circle', 'tone' => 'danger'],
        self::INVITATION_ACCEPTED    => ['icon' => 'bi-person-plus', 'tone' => 'success'],
        self::REVIEW_SUBMITTED       => ['icon' => 'bi-star', 'tone' => 'info'],
        self::MODERATION_FLAGGED     => ['icon' => 'bi-flag', 'tone' => 'warning'],
        self::MODERATION_BLOCKED     => ['icon' => 'bi-slash-circle', 'tone' => 'danger'],
        self::MODERATION_UNBLOCKED   => ['icon' => 'bi-check-circle', 'tone' => 'success'],
        self::MODERATION_REMOVED     => ['icon' => 'bi-trash', 'tone' => 'danger'],
        self::REPORT_SUBMITTED       => ['icon' => 'bi-flag', 'tone' => 'warning'],
        self::SUPPORT_OPENED         => ['icon' => 'bi-life-preserver', 'tone' => 'warning'],
        self::SUPPORT_CLIENT_REPLIED => ['icon' => 'bi-chat-left-text', 'tone' => 'info'],
        self::SUPPORT_ASSIGNED       => ['icon' => 'bi-person-check', 'tone' => 'info'],
        self::SUPPORT_TRANSFERRED    => ['icon' => 'bi-arrow-left-right', 'tone' => 'warning'],
        self::SUPPORT_REPLIED        => ['icon' => 'bi-chat-left-dots', 'tone' => 'info'],
        self::SUPPORT_RESOLVED       => ['icon' => 'bi-check-circle', 'tone' => 'success'],
    ];

    /** Shown for an event_type no longer in EVENTS */
    private const UNKNOWN = ['icon' => 'bi-bell', 'tone' => 'info'];

    private NotificationMasterModel $notifications;

    public function __construct(?NotificationMasterModel $notifications = null)
    {
        $this->notifications = $notifications ?? model(NotificationMasterModel::class);
    }

    /**
     * Notify the staff of the departments who are still working (active or on probation, with an active account)
     * @param list<string>     $departments otternova_department.department_code values, such as ['EXE', 'FIN']
     * @param string           $eventType   One of EVENTS
     * @param array            $params      The placeholders of its message
     * @param string|null      $targetUrl   A path in the Admin app, such as /admin/clients/invoices/view/{public_id}
     * @param array{string, int}|null $subject [table, id] the notification is about
     * @param int|null         $exceptId    auth_master.id left out: the one who did it
     * @return int How many were notified
     */
    public function toDepartments(array $departments, string $eventType, array $params, ?string $targetUrl, ?array $subject = null, ?int $exceptId = null): int
    {
        $db = db_connect();
        $ids = $db->table('staff_master s')
            ->select('s.auth_id')
            ->join('otternova_department d', 'd.id = s.department_id', 'inner')
            ->join('auth_master a', 'a.id = s.auth_id', 'inner')
            ->whereIn('d.department_code', $departments === [] ? [''] : $departments)
            ->whereIn('s.employment_status', [StaffMasterModel::STATUS_ACTIVE, StaffMasterModel::STATUS_PROBATION])
            ->where('a.account_status', 'A')
            ->get()->getResultArray();

        return $this->send(array_column($ids, 'auth_id'), $eventType, $params, $targetUrl, $subject, null, $exceptId);
    }

    /**
     * Notify the business's active clients of these roles
     * @param int          $businessId
     * @param list<string> $roles       BusinessClientLinkModel::ROLE_ constants
     * @param string       $eventType   One of EVENTS
     * @param array        $params
     * @param string|null  $targetUrl   A path in the Client app, such as /admin/plans
     * @param array{string, int}|null $subject
     * @param int|null     $exceptId
     * @return int How many were notified
     */
    public function toBusiness(int $businessId, array $roles, string $eventType, array $params, ?string $targetUrl, ?array $subject = null, ?int $exceptId = null): int
    {
        $ids = db_connect()->table('business_client_link l')
            ->select('c.auth_id')
            ->join('client_master c', 'c.id = l.client_id', 'inner')
            ->join('auth_master a', 'a.id = c.auth_id', 'inner')
            ->where('l.business_id', $businessId)
            ->where('l.client_status', BusinessClientLinkModel::STATUS_ACTIVE)
            ->whereIn('l.client_role', $roles === [] ? [''] : $roles)
            ->where('a.account_status', 'A')
            ->get()->getResultArray();

        return $this->send(array_column($ids, 'auth_id'), $eventType, $params, $targetUrl, $subject, $businessId, $exceptId);
    }

    /**
     * Notify one account
     * @return int 1, or 0 when it is $exceptId
     */
    public function toAccount(int $authId, string $eventType, array $params, ?string $targetUrl, ?array $subject = null, ?int $businessId = null, ?int $exceptId = null): int
    {
        return $this->send([$authId], $eventType, $params, $targetUrl, $subject, $businessId, $exceptId);
    }

    /**
     * Notify people of a business by their client_master ids (the people booked for a service), who are still active
     * in it
     * @param list<int> $clientIds
     * @return int How many were notified
     */
    public function toClients(int $businessId, array $clientIds, string $eventType, array $params, ?string $targetUrl, ?array $subject = null, ?int $exceptId = null): int
    {
        if ($clientIds === []) {
            return 0;
        }
        $ids = db_connect()->table('business_client_link l')
            ->select('c.auth_id')
            ->join('client_master c', 'c.id = l.client_id', 'inner')
            ->join('auth_master a', 'a.id = c.auth_id', 'inner')
            ->where('l.business_id', $businessId)->whereIn('l.client_id', array_values(array_unique($clientIds)))
            ->where('l.client_status', BusinessClientLinkModel::STATUS_ACTIVE)
            ->where('a.account_status', 'A')
            ->get()->getResultArray();

        return $this->send(array_column($ids, 'auth_id'), $eventType, $params, $targetUrl, $subject, $businessId, $exceptId);
    }

    /**
     * Notify the people working at stores of a business (business_store_client_link), or its owners and managers
     * when nobody does
     * @param list<int> $storeIds
     * @return int How many were notified
     */
    public function toStoreStaff(int $businessId, array $storeIds, string $eventType, array $params, ?string $targetUrl, ?array $subject = null, ?int $exceptId = null): int
    {
        $clients = $storeIds === [] ? [] : array_map('intval', array_column(db_connect()->table('business_store_client_link')->select('client_id')
            ->where('business_id', $businessId)->whereIn('store_id', array_values(array_unique($storeIds)))->where('link_status', 'A')
            ->get()->getResultArray(), 'client_id'));
        $sent = $this->toClients($businessId, $clients, $eventType, $params, $targetUrl, $subject, $exceptId);

        return $sent > 0 ? $sent : $this->toBusiness($businessId, [BusinessClientLinkModel::ROLE_OWNER, BusinessClientLinkModel::ROLE_MANAGER],
            $eventType, $params, $targetUrl, $subject, $exceptId);
    }

    /**
     * Mark every unread notification of the subject read, for everyone: someone has handled it (another FIN staff
     * member approved the payment)
     * @param string      $table
     * @param int         $id
     * @param string|null $eventType Only these; every event of the subject when null
     * @return int How many were marked
     */
    public function markSubjectRead(string $table, int $id, ?string $eventType = null): int
    {
        return $this->notifications->markSubjectRead($table, $id, $eventType);
    }

    /**
     * A row as the apps show it, its title and message in the request's language (Accept-Language), else the
     * default locale's
     * @param array $row notification_master row, with business_slug and business_name when it has a business
     * @return array
     */
    public static function present(array $row): array
    {
        $event  = self::EVENTS[$row['event_type']] ?? self::UNKNOWN;
        $params = json_decode((string) ($row['message_params'] ?? ''), true);
        $params = is_array($params) ? $params : [];

        return [
            'public_id'  => $row['public_id'],
            'event_type' => $row['event_type'],
            'title'      => self::line($row['event_type'] . '.title', $params),
            'message'    => self::line($row['event_type'] . '.message', $params),
            'icon'       => $event['icon'],
            'tone'       => $event['tone'],
            'target_url' => $row['target_url'],
            'business'   => empty($row['business_id']) ? null : [
                'business_slug' => $row['business_slug'] ?? null,
                'business_name' => $row['business_name'] ?? null,
            ],
            'is_read'    => $row['read_at'] !== null,
            'read_at'    => $row['read_at'],
            'created_at' => $row['created_at'],
        ];
    }

    /**
     * @param list<int|string> $authIds
     * @return int
     */
    private function send(array $authIds, string $eventType, array $params, ?string $targetUrl, ?array $subject, ?int $businessId, ?int $exceptId): int
    {
        if (! isset(self::EVENTS[$eventType])) {
            throw new InvalidArgumentException('Unknown notification event: ' . $eventType);
        }
        if ($targetUrl !== null && ! str_starts_with($targetUrl, '/')) {
            throw new InvalidArgumentException('target_url must be a path in the app: ' . $targetUrl);
        }
        $authIds = array_values(array_unique(array_map('intval', $authIds)));
        $authIds = array_values(array_filter($authIds, static fn (int $id): bool => $id !== $exceptId));
        if ($authIds === []) {
            return 0;
        }

        $rows = [];
        foreach ($authIds as $authId) {
            $rows[] = [
                'public_id'      => $this->notifications->newPublicId(),
                'auth_id'        => $authId,
                'business_id'    => $businessId,
                'event_type'     => $eventType,
                'message_params' => $params === [] ? null : json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'target_url'     => $targetUrl,
                'subject_table'  => $subject[0] ?? null,
                'subject_id'     => isset($subject[1]) ? (int) $subject[1] : null,
            ];
        }
        $this->notifications->insertRows($rows);

        return count($rows);
    }

    /**
     * Notification.<key> in the request's locale, or in the default one while it has no translation there yet
     */
    private static function line(string $key, array $params): string
    {
        foreach ($params as $name => $value) {
            if (is_string($value) && str_starts_with($value, 'lang:')) {
                $params[$name] = self::line(substr($value, 5), []);
            }
        }
        $line = lang('Notification.' . $key, $params, service('request')->getLocale());
        if ($line === 'Notification.' . $key) {
            $line = lang('Notification.' . $key, $params, config('App')->defaultLocale);
        }

        return $line;
    }
}
