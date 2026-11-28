<?php

namespace App\Models;

use App\Libraries\ActivityLog;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use Config\SupportTicket;
use Throwable;

/**
 * Model for support_ticket and its timeline, support_ticket_event: the tickets the people of a business open in
 * otternova_client and Otternova's staff answer in otternova_admin.
 *
 * The client side: every active person of the business sees all of its tickets, by public_id, and only the messages
 * (M), the staff replies (R) and the changes of status (S) of their timelines, the staff shown as Otternova Support;
 * the staff's notes, assignments, priorities, departments and response_due_at are never sent to them.
 *
 * The staff side: the departments in Config\SupportTicket::$seeAllDepartments see every ticket; any other staff
 * member sees the tickets of their department (its categories in Config\SupportTicket::$routing while the ticket has
 * no department_code, or the ones moved to it) and the ones assigned to them. scopeForStaff() is that rule.
 *
 * Every change is a support_ticket_event and is logged to log_activity in the same transaction. The status is read
 * again inside the transaction before it is changed.
 */
class SupportTicketModel extends Model
{
    use PublicIdTrait;
    use TransactionTrait;

    public const TABLE       = 'support_ticket';
    public const EVENT_TABLE = 'support_ticket_event';

    public const STATUS_NEW      = 'N';
    public const STATUS_OPEN     = 'O';
    public const STATUS_WAITING  = 'W';
    public const STATUS_RESOLVED = 'R';
    public const STATUS_CLOSED   = 'C';

    /** What a status is called, for the activity log */
    public const STATUS_NAMES = [
        self::STATUS_NEW      => 'new',
        self::STATUS_OPEN     => 'open',
        self::STATUS_WAITING  => 'waiting on client',
        self::STATUS_RESOLVED => 'resolved',
        self::STATUS_CLOSED   => 'closed',
    ];

    /** The statuses that still need the staff: what the queue shows by default */
    public const ACTIVE_STATUSES = [self::STATUS_NEW, self::STATUS_OPEN];

    public const CATEGORIES = ['B', 'A', 'O', 'M', 'T', 'Q', 'F', 'X'];
    public const PRIORITIES = ['L', 'N', 'H', 'U'];

    public const EVENT_MESSAGE    = 'M'; // by the business's people
    public const EVENT_REPLY      = 'R'; // by the staff, seen by the client
    public const EVENT_NOTE       = 'N'; // by the staff, never seen by the client
    public const EVENT_STATUS     = 'S';
    public const EVENT_ASSIGNED   = 'A';
    public const EVENT_PRIORITY   = 'P';
    public const EVENT_DEPARTMENT = 'D';

    /** The events the client sees */
    public const CLIENT_EVENTS = [self::EVENT_MESSAGE, self::EVENT_REPLY, self::EVENT_STATUS];

    /** The length of a list row's excerpt, in characters */
    private const EXCERPT_LENGTH = 120;

    protected $table            = self::TABLE;
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [];
    protected $useTimestamps    = false;

    /** public_id: CHAR(12), see PublicIdTrait */
    protected int $publicIdLength = 12;

    private ?SupportTicket $config = null;

    /**
     * The reference people quote, such as SUP-000042
     * @param int $id support_ticket.id
     * @return string
     */
    public static function reference(int $id): string
    {
        return 'SUP-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * The departments a ticket goes to: the one it was moved to, else its category's
     * @param array $ticket With category and department_code
     * @return list<string>
     */
    public function departmentsOf(array $ticket): array
    {
        if (($ticket['department_code'] ?? null) !== null && $ticket['department_code'] !== '') {
            return [$ticket['department_code']];
        }

        return $this->config()->routing[$ticket['category']] ?? [];
    }

    /**
     * Whether the staff member sees every ticket
     * @param string|null $department Their department_code
     * @return bool
     */
    public function seesAll(?string $department): bool
    {
        return $department !== null && in_array($department, $this->config()->seeAllDepartments, true);
    }

    // --- the client side ---

    /**
     * Open a ticket for the business, with its first message, logged in the same transaction
     * @param int    $businessId
     * @param int    $actorId  auth_master.id of who opens it
     * @param array  $fields   Validated: subject, category, message, locale
     * @param string $planCode The business's plan now, for response_due_at
     * @return array{id: int, public_id: string}
     * @throws Throwable When a write fails; nothing is written then
     */
    public function openTicket(int $businessId, int $actorId, array $fields, string $planCode): array
    {
        return $this->inTransaction(function () use ($businessId, $actorId, $fields, $planCode): array {
            $now = Time::now('UTC');
            $row = [
                'public_id'       => $this->newPublicId(),
                'business_id'     => $businessId,
                'opened_by'       => $actorId,
                'subject'         => $fields['subject'],
                'category'        => $fields['category'],
                'priority'        => 'N',
                'ticket_status'   => self::STATUS_NEW,
                'locale'          => $fields['locale'],
                'response_due_at' => $now->addHours($this->config()->responseTargetFor($planCode))->format('Y-m-d H:i:s'),
                'last_client_at'  => $now->format('Y-m-d H:i:s'),
                'created_at'      => $now->format('Y-m-d H:i:s'),
                'updated_at'      => $now->format('Y-m-d H:i:s'),
            ];
            $this->db->table($this->table)->insert($row);
            $id = (int) $this->db->insertID();
            $this->insertEvent($id, $businessId, ['event_type' => self::EVENT_MESSAGE, 'event_text' => $fields['message'], 'auth_id' => $actorId]);
            (new ActivityLog())->inserted($actorId, 'Opened support ticket ' . self::reference($id) . ' for business ' . $businessId,
                $this->table, $id, $row);

            return ['id' => $id, 'public_id' => $row['public_id']];
        });
    }

    /**
     * One page of the business's tickets, the latest activity first. search matches the subject and the reference.
     * @param int         $businessId
     * @param int         $start
     * @param int         $length
     * @param string      $search
     * @param string|null $status One of the STATUS_ constants; null for every ticket
     * @return array{records_total: int, records_filtered: int, rows: list<array>}
     */
    public function listForBusiness(int $businessId, int $start, int $length, string $search, ?string $status): array
    {
        $builder = $this->db->table($this->table . ' t')
            ->select('t.id, t.public_id, t.subject, t.category, t.ticket_status, t.last_client_at, t.last_staff_at, t.created_at, t.updated_at, '
                . 'o.full_name AS opened_by_name')
            ->join('auth_master o', 'o.id = t.opened_by', 'left')
            ->where('t.business_id', $businessId);
        if ($status !== null) {
            $builder->where('t.ticket_status', $status);
        }
        $total = $builder->countAllResults(false);
        $this->search($builder, $search);
        $filtered = $search === '' ? $total : $builder->countAllResults(false);
        $rows     = $builder->orderBy('t.updated_at', 'DESC')->orderBy('t.id', 'DESC')->limit($length, $start)->get()->getResultArray();

        return ['records_total' => $total, 'records_filtered' => $filtered, 'rows' => array_map(static function (array $row): array {
            $row['reference'] = self::reference((int) $row['id']);
            unset($row['id']);

            return $row;
        }, $rows)];
    }

    /**
     * How many of the business's tickets wait for its people's answer: the badge of the Client app
     * @param int $businessId
     * @return int
     */
    public function waitingCount(int $businessId): int
    {
        return $this->db->table($this->table)
            ->where('business_id', $businessId)
            ->where('ticket_status', self::STATUS_WAITING)
            ->countAllResults();
    }

    /**
     * One ticket of the business, with what the client may see of it; null when it has no such ticket. id and
     * business_id are for the other methods; the API does not send them.
     * @param int   $businessId
     * @param mixed $publicId From the request
     * @return array|null
     */
    public function findForBusiness(int $businessId, mixed $publicId): ?array
    {
        if (! $this->wellFormed($publicId)) {
            return null;
        }
        $row = $this->db->table($this->table . ' t')
            ->select('t.id, t.business_id, t.public_id, t.subject, t.category, t.ticket_status, t.locale, t.resolved_at, t.closed_at, '
                . 't.created_at, t.updated_at, o.full_name AS opened_by_name')
            ->join('auth_master o', 'o.id = t.opened_by', 'left')
            ->where('t.business_id', $businessId)
            ->where('t.public_id', $publicId)
            ->get()->getRowArray();
        if ($row === null) {
            return null;
        }
        $row['id']          = (int) $row['id'];
        $row['business_id'] = (int) $row['business_id'];
        $row['reference']   = self::reference($row['id']);

        return $row;
    }

    /**
     * The timeline the client sees, oldest first: messages, staff replies and changes of status. A staff member is
     * never named: author_name is null and is_staff true.
     * @param array $ticket   From findForBusiness()
     * @param int   $viewerId auth_master.id of who is looking, for is_own
     * @return list<array{public_id: string, event_type: string, event_text: string|null, from_status: string|null,
     *     to_status: string|null, author_name: string|null, is_staff: bool, is_own: bool, created_at: string}>
     */
    public function clientTimeline(array $ticket, int $viewerId): array
    {
        $rows = $this->events($ticket['id'], self::CLIENT_EVENTS);

        return array_map(static function (array $row) use ($viewerId): array {
            $isStaff = $row['account_type'] === 'S' || $row['event_type'] === self::EVENT_REPLY;

            return [
                'public_id'   => $row['public_id'],
                'event_type'  => $row['event_type'],
                'event_text'  => $row['event_text'],
                'from_status' => $row['event_type'] === self::EVENT_STATUS ? $row['from_value'] : null,
                'to_status'   => $row['event_type'] === self::EVENT_STATUS ? $row['to_value'] : null,
                'author_name' => $isStaff ? null : $row['author_name'],
                'is_staff'    => $isStaff,
                'is_own'      => $row['auth_id'] !== null && (int) $row['auth_id'] === $viewerId,
                'created_at'  => $row['created_at'],
            ];
        }, $rows);
    }

    /**
     * A message from the business's people on a ticket that is not closed: a ticket waiting on them or resolved goes
     * back to the staff (open); a new one stays new.
     * @param array  $ticket  From findForBusiness() or findForStaff()
     * @param string $text    Trimmed, 1 to messageMaxLength characters
     * @param int    $actorId
     * @return string|null The status after it; null when the ticket is closed (nothing is written)
     * @throws Throwable When a write fails; nothing is written then
     */
    public function clientReply(array $ticket, string $text, int $actorId): ?string
    {
        return $this->inTransaction(function () use ($ticket, $text, $actorId): ?string {
            $stored = $this->stored($ticket['id']);
            if ($stored === null || $stored['ticket_status'] === self::STATUS_CLOSED) {
                return null;
            }
            $now     = $this->now();
            $changes = ['last_client_at' => $now, 'updated_at' => $now];
            $this->insertEvent($ticket['id'], (int) $stored['business_id'], ['event_type' => self::EVENT_MESSAGE, 'event_text' => $text, 'auth_id' => $actorId]);
            $status = $stored['ticket_status'];
            if (in_array($status, [self::STATUS_WAITING, self::STATUS_RESOLVED], true)) {
                $status = self::STATUS_OPEN;
                $this->statusChanges($stored, $status, $actorId, $changes);
            }
            $this->db->table($this->table)->where('id', $ticket['id'])->update($changes);
            (new ActivityLog())->updated($actorId, 'Replied to support ticket ' . self::reference($ticket['id']), $this->table, $ticket['id'],
                array_intersect_key($stored, $changes), $changes);

            return $status;
        });
    }

    // --- the staff side ---

    /**
     * One page of the tickets the staff member may see, the most urgent first: by response_due_at for the ones not
     * yet answered, then the latest activity.
     * @param int         $viewerId   auth_master.id
     * @param string|null $department Their department_code
     * @param int         $start
     * @param int         $length
     * @param string      $search     Matches the subject, the reference and the business's name
     * @param array       $filters    status ('' for new and open, 'ALL' for every status, or one status), category,
     *                                department, assigned ('me', 'none' or ''), overdue (bool)
     * @return array{records_total: int, records_filtered: int, rows: list<array>}
     */
    public function listForStaff(int $viewerId, ?string $department, int $start, int $length, string $search, array $filters): array
    {
        $builder = $this->selectForStaff();
        $this->scopeForStaff($builder, $viewerId, $department);
        $total  = $builder->countAllResults(false);
        $status = $filters['status'] ?? '';
        if ($status === '') {
            $builder->whereIn('t.ticket_status', self::ACTIVE_STATUSES);
        } elseif ($status !== 'ALL') {
            $builder->where('t.ticket_status', $status);
        }
        if (($filters['category'] ?? '') !== '') {
            $builder->where('t.category', $filters['category']);
        }
        if (($filters['department'] ?? '') !== '') {
            $this->inDepartment($builder, $filters['department']);
        }
        if (($filters['assigned'] ?? '') === 'me') {
            $builder->where('t.assigned_to', $viewerId);
        } elseif (($filters['assigned'] ?? '') === 'none') {
            $builder->where('t.assigned_to', null);
        }
        if (! empty($filters['overdue'])) {
            $builder->where('t.first_response_at', null)->where('t.response_due_at <', $this->now())
                ->whereNotIn('t.ticket_status', [self::STATUS_RESOLVED, self::STATUS_CLOSED]);
        }
        $this->search($builder, $search, true);
        $filtered = $builder->countAllResults(false);
        $rows     = $builder
            ->orderBy('(CASE WHEN t.first_response_at IS NULL THEN 0 ELSE 1 END)', 'ASC', false)
            ->orderBy('t.response_due_at', 'ASC')
            ->orderBy('t.updated_at', 'DESC')
            ->limit($length, $start)->get()->getResultArray();

        return ['records_total' => $total, 'records_filtered' => $filtered, 'rows' => array_map(fn (array $row): array => $this->staffRow($row, false), $rows)];
    }

    /**
     * How many tickets wait for the staff member: the new and open ones they may see, and those of them assigned to
     * them; for the Admin app's badge
     * @param int         $viewerId
     * @param string|null $department
     * @return array{waiting: int, mine: int, overdue: int}
     */
    public function staffCounts(int $viewerId, ?string $department): array
    {
        $count = function (callable $more) use ($viewerId, $department): int {
            $builder = $this->db->table($this->table . ' t')->whereIn('t.ticket_status', self::ACTIVE_STATUSES);
            $this->scopeForStaff($builder, $viewerId, $department);
            $more($builder);

            return $builder->countAllResults();
        };

        return [
            'waiting' => $count(static fn () => null),
            'mine'    => $count(static fn (BaseBuilder $b) => $b->where('t.assigned_to', $viewerId)),
            'overdue' => $count(fn (BaseBuilder $b) => $b->where('t.first_response_at', null)->where('t.response_due_at <', $this->now())),
        ];
    }

    /**
     * One ticket the staff member may see, with everything about it; null otherwise
     * @param int         $viewerId
     * @param string|null $department
     * @param mixed       $publicId
     * @return array|null
     */
    public function findForStaff(int $viewerId, ?string $department, mixed $publicId): ?array
    {
        if (! $this->wellFormed($publicId)) {
            return null;
        }
        $builder = $this->selectForStaff()
            ->select('t.business_id, t.opened_by, t.locale, t.first_response_at, t.first_response_seconds, t.resolved_at, t.closed_at, '
                . 'r.full_name AS resolved_by_name, b.business_slug, o.email_address AS opened_by_email')
            ->join('auth_master r', 'r.id = t.resolved_by', 'left')
            ->where('t.public_id', $publicId);
        $this->scopeForStaff($builder, $viewerId, $department);
        $row = $builder->get()->getRowArray();

        return $row === null ? null : $this->staffRow($row, true);
    }

    /**
     * The whole timeline, oldest first, for the staff: every event with who made it
     * @param array $ticket From findForStaff()
     * @return list<array>
     */
    public function staffTimeline(array $ticket): array
    {
        return array_map(static function (array $row): array {
            $row['is_staff'] = $row['account_type'] === 'S';
            unset($row['auth_id'], $row['account_type']);

            return $row;
        }, $this->events($ticket['id']));
    }

    /**
     * A staff reply the client sees. The first one sets first_response_at/by/seconds. The ticket then becomes
     * $status: waiting on the client (the usual), open (the staff will come back) or resolved.
     * @param array  $ticket From findForStaff()
     * @param string $text
     * @param string $status STATUS_WAITING, STATUS_OPEN or STATUS_RESOLVED
     * @param int    $actorId
     * @return bool false when the ticket is closed (nothing is written)
     * @throws Throwable When a write fails; nothing is written then
     */
    public function staffReply(array $ticket, string $text, string $status, int $actorId): bool
    {
        return $this->inTransaction(function () use ($ticket, $text, $status, $actorId): bool {
            $stored = $this->stored($ticket['id']);
            if ($stored === null || $stored['ticket_status'] === self::STATUS_CLOSED) {
                return false;
            }
            $now     = $this->now();
            $changes = ['last_staff_at' => $now, 'updated_at' => $now];
            if ($stored['first_response_at'] === null) {
                $changes['first_response_at']      = $now;
                $changes['first_response_by']      = $actorId;
                $changes['first_response_seconds'] = max(0, strtotime($now . ' UTC') - strtotime($stored['created_at'] . ' UTC'));
            }
            $this->insertEvent($ticket['id'], (int) $stored['business_id'], ['event_type' => self::EVENT_REPLY, 'event_text' => $text, 'auth_id' => $actorId]);
            if ($stored['ticket_status'] !== $status) {
                $this->statusChanges($stored, $status, $actorId, $changes);
            }
            $this->db->table($this->table)->where('id', $ticket['id'])->update($changes);
            (new ActivityLog())->updated($actorId, 'Replied to support ticket ' . self::reference($ticket['id']), $this->table, $ticket['id'],
                array_intersect_key($stored, $changes), $changes);

            return true;
        });
    }

    /**
     * A note for the staff only; any ticket, closed ones too
     * @param array  $ticket From findForStaff()
     * @param string $text
     * @param int    $actorId
     * @return void
     * @throws Throwable
     */
    public function addNote(array $ticket, string $text, int $actorId): void
    {
        $this->inTransaction(function () use ($ticket, $text, $actorId): void {
            $row = ['event_type' => self::EVENT_NOTE, 'event_text' => $text, 'auth_id' => $actorId];
            [$id, $publicId] = $this->insertEvent($ticket['id'], $ticket['business_id'], $row);
            $this->db->table($this->table)->where('id', $ticket['id'])->update(['updated_at' => $this->now()]);
            (new ActivityLog())->inserted($actorId, 'Added a note to support ticket ' . self::reference($ticket['id']), self::EVENT_TABLE, $id,
                ['public_id' => $publicId] + $row);
        });
    }

    /**
     * Change the status, by a staff member or by the business's people (resolving their own ticket)
     * @param array  $ticket  From findForStaff() or findForBusiness()
     * @param string $status  One of the STATUS_ constants
     * @param int    $actorId
     * @return bool Whether it changed
     * @throws Throwable
     */
    public function setStatus(array $ticket, string $status, int $actorId): bool
    {
        return $this->inTransaction(function () use ($ticket, $status, $actorId): bool {
            $stored = $this->stored($ticket['id']);
            if ($stored === null || $stored['ticket_status'] === $status) {
                return false;
            }
            $changes = ['updated_at' => $this->now()];
            $this->statusChanges($stored, $status, $actorId, $changes);
            $this->db->table($this->table)->where('id', $ticket['id'])->update($changes);
            (new ActivityLog())->updated($actorId, 'Marked support ticket ' . self::reference($ticket['id']) . ' ' . self::STATUS_NAMES[$status],
                $this->table, $ticket['id'], array_intersect_key($stored, $changes), $changes);

            return true;
        });
    }

    /**
     * @param array  $ticket   From findForStaff()
     * @param string $priority One of PRIORITIES
     * @param int    $actorId
     * @return bool Whether it changed
     * @throws Throwable
     */
    public function setPriority(array $ticket, string $priority, int $actorId): bool
    {
        return $this->changeColumn($ticket, 'priority', $priority, self::EVENT_PRIORITY, $priority, $actorId, 'Set the priority of');
    }

    /**
     * Assign the ticket to a staff member, or to nobody
     * @param array    $ticket     From findForStaff()
     * @param int|null $assigneeId auth_master.id; null for nobody
     * @param int      $actorId
     * @return bool Whether it changed
     * @throws Throwable
     */
    public function assign(array $ticket, ?int $assigneeId, int $actorId): bool
    {
        $publicId = $assigneeId === null ? null : model(AuthMasterModel::class)->publicIdOf($assigneeId);

        return $this->changeColumn($ticket, 'assigned_to', $assigneeId, self::EVENT_ASSIGNED, $publicId, $actorId, 'Assigned');
    }

    /**
     * Move the ticket to one department; it is assigned to nobody again unless its assignee sees all tickets or is of
     * that department
     * @param array  $ticket     From findForStaff()
     * @param string $department department_code
     * @param int    $actorId
     * @return bool Whether it changed
     * @throws Throwable
     */
    public function transfer(array $ticket, string $department, int $actorId): bool
    {
        return $this->inTransaction(function () use ($ticket, $department, $actorId): bool {
            $stored = $this->stored($ticket['id']);
            if ($stored === null || $this->departmentsOf($stored) === [$department]) {
                return false;
            }
            $changes = ['department_code' => $department, 'updated_at' => $this->now()];
            if ($stored['assigned_to'] !== null) {
                $code = model(OtternovaDepartmentModel::class)->codeOfStaff((int) $stored['assigned_to']);
                if ($code !== $department && ! $this->seesAll($code)) {
                    $changes['assigned_to'] = null;
                }
            }
            $this->insertEvent($ticket['id'], (int) $stored['business_id'], ['event_type' => self::EVENT_DEPARTMENT,
                'from_value' => implode(',', $this->departmentsOf($stored)), 'to_value' => $department, 'auth_id' => $actorId]);
            $this->db->table($this->table)->where('id', $ticket['id'])->update($changes);
            (new ActivityLog())->updated($actorId, 'Moved support ticket ' . self::reference($ticket['id']) . ' to ' . $department,
                $this->table, $ticket['id'], array_intersect_key($stored, $changes), $changes);

            return true;
        });
    }

    /**
     * The staff members a ticket may be assigned to: active ones (or on probation, with an active account) of the
     * departments that see every ticket or of the ticket's departments
     * @param array $ticket From findForStaff()
     * @return list<array{public_id: string, full_name: string, department_code: string}>
     */
    public function assignableStaff(array $ticket): array
    {
        $departments = array_values(array_unique(array_merge($this->config()->seeAllDepartments, $this->departmentsOf($ticket))));

        return $this->db->table('staff_master s')
            ->select('a.public_id, a.full_name, d.department_code')
            ->join('auth_master a', 'a.id = s.auth_id', 'inner')
            ->join('otternova_department d', 'd.id = s.department_id', 'inner')
            ->whereIn('d.department_code', $departments)
            ->whereIn('s.employment_status', [StaffMasterModel::STATUS_ACTIVE, StaffMasterModel::STATUS_PROBATION])
            ->where('a.account_status', 'A')
            ->orderBy('d.department_code', 'ASC')->orderBy('a.full_name', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * The auth_master.id of an assignable staff member of the ticket, by their public_id; null when they are not one
     * @param array $ticket
     * @param mixed $publicId
     * @return int|null
     */
    public function assignableId(array $ticket, mixed $publicId): ?int
    {
        if (! is_string($publicId) || $publicId === '') {
            return null;
        }
        foreach ($this->assignableStaff($ticket) as $staff) {
            if ($staff['public_id'] === $publicId) {
                return model(AuthMasterModel::class)->idOfPublicId($publicId);
            }
        }

        return null;
    }

    /**
     * Who of the business has written on the ticket, with who opened it: the people its staff replies notify
     * @param array $ticket With id and opened_by
     * @return list<int> auth_master ids
     */
    public function clientParticipants(array $ticket): array
    {
        $rows = $this->db->table(self::EVENT_TABLE . ' e')
            ->distinct()->select('e.auth_id')
            ->join('auth_master a', 'a.id = e.auth_id', 'inner')
            ->where('e.ticket_id', $ticket['id'])
            ->where('e.event_type', self::EVENT_MESSAGE)
            ->where('a.account_type', 'C')
            ->get()->getResultArray();
        $ids   = array_map('intval', array_column($rows, 'auth_id'));
        $ids[] = (int) ($ticket['opened_by'] ?? $this->stored($ticket['id'])['opened_by'] ?? 0);

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Limit a builder over support_ticket t to what the staff member may see
     * @param BaseBuilder $builder
     * @param int         $viewerId
     * @param string|null $department
     * @return void
     */
    public function scopeForStaff(BaseBuilder $builder, int $viewerId, ?string $department): void
    {
        if ($this->seesAll($department)) {
            return;
        }
        $builder->groupStart()->where('t.assigned_to', $viewerId);
        if ($department !== null) {
            $builder->orGroupStart();
            $this->inDepartment($builder, $department);
            $builder->groupEnd();
        }
        $builder->groupEnd();
    }

    // --- helpers ---

    /**
     * The tickets of a department: moved to it, or of its categories while not moved anywhere
     */
    private function inDepartment(BaseBuilder $builder, string $department): void
    {
        $categories = array_keys(array_filter($this->config()->routing, static fn (array $codes): bool => in_array($department, $codes, true)));
        $builder->groupStart()->where('t.department_code', $department);
        if ($categories !== []) {
            $builder->orGroupStart()->where('t.department_code', null)->whereIn('t.category', $categories)->groupEnd();
        }
        $builder->groupEnd();
    }

    /**
     * Fills $changes with a change of status and adds its S event
     */
    private function statusChanges(array $stored, string $status, int $actorId, array &$changes): void
    {
        $now                      = $this->now();
        $changes['ticket_status'] = $status;
        if ($status === self::STATUS_RESOLVED) {
            $changes['resolved_at'] = $now;
            $changes['resolved_by'] = $actorId;
        } elseif ($status !== self::STATUS_CLOSED && $stored['resolved_at'] !== null) {
            $changes['resolved_at'] = null;
            $changes['resolved_by'] = null;
        }
        if ($status === self::STATUS_CLOSED) {
            $changes['closed_at'] = $now;
        } elseif ($stored['closed_at'] !== null) {
            $changes['closed_at'] = null;
        }
        $this->insertEvent((int) $stored['id'], (int) $stored['business_id'], [
            'event_type' => self::EVENT_STATUS, 'from_value' => $stored['ticket_status'], 'to_value' => $status, 'auth_id' => $actorId,
        ]);
    }

    /**
     * Change one column of the ticket with its event and log
     */
    private function changeColumn(array $ticket, string $column, mixed $value, string $eventType, ?string $eventValue, int $actorId, string $summary): bool
    {
        return $this->inTransaction(function () use ($ticket, $column, $value, $eventType, $eventValue, $actorId, $summary): bool {
            $stored = $this->stored($ticket['id']);
            if ($stored === null || (string) $stored[$column] === (string) $value) {
                return false;
            }
            $from = $stored[$column];
            if ($column === 'assigned_to' && $from !== null) {
                $from = model(AuthMasterModel::class)->publicIdOf((int) $from);
            }
            $changes = [$column => $value, 'updated_at' => $this->now()];
            $this->insertEvent($ticket['id'], (int) $stored['business_id'], ['event_type' => $eventType,
                'from_value' => $from, 'to_value' => $eventValue, 'auth_id' => $actorId]);
            $this->db->table($this->table)->where('id', $ticket['id'])->update($changes);
            (new ActivityLog())->updated($actorId, $summary . ' support ticket ' . self::reference($ticket['id']), $this->table, $ticket['id'],
                array_intersect_key($stored, $changes), $changes);

            return true;
        });
    }

    /**
     * The ticket as stored, read inside a transaction before a change
     */
    private function stored(int $id): ?array
    {
        return $this->db->table($this->table)->where('id', $id)->get()->getRowArray();
    }

    /**
     * The events of a ticket, oldest first, with their authors
     * @param int               $ticketId
     * @param list<string>|null $types
     * @return list<array>
     */
    private function events(int $ticketId, ?array $types = null): array
    {
        $builder = $this->db->table(self::EVENT_TABLE . ' e')
            ->select('e.public_id, e.event_type, e.event_text, e.from_value, e.to_value, e.auth_id, a.full_name AS author_name, '
                . 'a.account_type, e.created_at')
            ->join('auth_master a', 'a.id = e.auth_id', 'left')
            ->where('e.ticket_id', $ticketId);
        if ($types !== null) {
            $builder->whereIn('e.event_type', $types);
        }

        return $builder->orderBy('e.id', 'ASC')->get()->getResultArray();
    }

    /**
     * @return array{0: int, 1: string} The event's id and public_id
     */
    private function insertEvent(int $ticketId, int $businessId, array $row): array
    {
        $publicId = $this->newPublicIdIn(self::EVENT_TABLE);
        $this->db->table(self::EVENT_TABLE)->insert(['public_id' => $publicId, 'ticket_id' => $ticketId, 'business_id' => $businessId,
            'created_at' => $this->now()] + $row);

        return [(int) $this->db->insertID(), $publicId];
    }

    /**
     * The staff's columns of a ticket
     */
    private function selectForStaff(): BaseBuilder
    {
        return $this->db->table($this->table . ' t')
            ->select('t.id, t.public_id, t.subject, t.category, t.priority, t.ticket_status, t.department_code, t.response_due_at, '
                . 't.first_response_at, t.last_client_at, t.last_staff_at, t.created_at, t.updated_at, '
                . 'b.business_name, b.business_slug, o.full_name AS opened_by_name, g.public_id AS assigned_to_public_id, g.full_name AS assigned_to_name')
            ->join('business_master b', 'b.id = t.business_id', 'inner')
            ->join('auth_master o', 'o.id = t.opened_by', 'left')
            ->join('auth_master g', 'g.id = t.assigned_to', 'left');
    }

    /**
     * A staff row typed, with its reference, departments and whether its first reply is overdue
     */
    private function staffRow(array $row, bool $keepIds): array
    {
        $row['id']          = (int) $row['id'];
        $row['reference']   = self::reference($row['id']);
        $row['departments'] = $this->departmentsOf($row);
        $row['is_overdue']  = $row['first_response_at'] === null
            && ! in_array($row['ticket_status'], [self::STATUS_RESOLVED, self::STATUS_CLOSED], true)
            && $row['response_due_at'] < $this->now();
        if ($keepIds) {
            $row['business_id']            = (int) $row['business_id'];
            $row['opened_by']              = (int) $row['opened_by'];
            $row['first_response_seconds'] = $row['first_response_seconds'] === null ? null : (int) $row['first_response_seconds'];
        } else {
            unset($row['id']);
        }

        return $row;
    }

    /**
     * Matches the subject and the reference (SUP-000042, or just 42), and for the staff the business's name
     */
    private function search(BaseBuilder $builder, string $search, bool $withBusiness = false): void
    {
        if ($search === '') {
            return;
        }
        $char = $this->db->likeEscapeChar;
        $term = str_replace([$char, '%', '_'], [$char . $char, $char . '%', $char . '_'], $search);
        $builder->groupStart()->like('t.subject', $term, 'both', null, true);
        if ($withBusiness) {
            $builder->orLike('b.business_name', $term, 'both', null, true);
        }
        if (preg_match('/^(?:SUP-?)?0*(\d{1,9})$/i', $search, $match)) {
            $builder->orWhere('t.id', (int) $match[1]);
        }
        $builder->groupEnd();
    }

    private function wellFormed(mixed $publicId): bool
    {
        return is_string($publicId) && preg_match('/^[0-9A-Za-z_-]{' . $this->publicIdLength . '}$/', $publicId) === 1;
    }

    private function now(): string
    {
        return Time::now('UTC')->format('Y-m-d H:i:s');
    }

    private function config(): SupportTicket
    {
        return $this->config ??= config(SupportTicket::class);
    }
}
