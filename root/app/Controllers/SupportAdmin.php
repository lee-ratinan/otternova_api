<?php

namespace App\Controllers;

use App\Libraries\ApiResponse;
use App\Libraries\Notifier;
use App\Libraries\SupportNotices;
use App\Models\OtternovaDepartmentModel;
use App\Models\SupportTicketModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\SupportTicket;
use Throwable;

/**
 * The Admin app's support queue (App\Models\SupportTicketModel), behind jwt:S and the department filter of
 * Config\Routes. The Executive Office and Client Experience see every ticket; any other department sees its
 * categories' tickets (Config\SupportTicket::$routing), the ones moved to it and the ones assigned to its people.
 * A ticket someone may not see answers 404, as if there were none. Tickets and staff are by their public_id; every
 * time is UTC. response_due_at and is_overdue are for the staff only.
 */
class SupportAdmin extends BaseController
{
    use BillingRequestTrait;

    /** What a staff reply may leave the ticket as */
    private const REPLY_STATUSES = [SupportTicketModel::STATUS_WAITING, SupportTicketModel::STATUS_OPEN, SupportTicketModel::STATUS_RESOLVED];

    /** The department_code of the signed-in staff member, read once per request */
    private ?string $department = null;
    private bool $departmentRead = false;

    /**
     * POST /staff/support/tickets { start, length, search, filters: {status, category, department, assigned, overdue} }
     * status: '' for new and open (the default), ALL, or N, O, W, R, C; category: one of the categories; department:
     * a department_code; assigned: me, none or ''; overdue: true for the unanswered ones past response_due_at.
     * Unanswered tickets first by response_due_at, then the latest activity.
     * { records_total, records_filtered, rows: [{public_id, reference, subject, category, priority, ticket_status,
     *   department_code, departments, response_due_at, is_overdue, first_response_at, last_client_at, last_staff_at,
     *   created_at, updated_at, business_name, business_slug, opened_by_name, assigned_to_public_id,
     *   assigned_to_name}], counts: {waiting, mine, overdue} }
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $input = $this->jsonInput();
        if ($input === null) {
            return ApiResponse::error(lang('Support.invalidRequest'), 422);
        }
        [$start, $length] = $this->page($input);
        $raw     = is_array($input['filters'] ?? null) ? $input['filters'] : [];
        $filters = [
            'status'     => strtoupper($this->text($raw, 'status')),
            'category'   => strtoupper($this->text($raw, 'category')),
            'department' => strtoupper($this->text($raw, 'department')),
            'assigned'   => strtolower($this->text($raw, 'assigned')),
            'overdue'    => filter_var($raw['overdue'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
        $errors = [];
        if ($filters['status'] !== '' && $filters['status'] !== 'ALL' && ! isset(SupportTicketModel::STATUS_NAMES[$filters['status']])) {
            $errors['status'] = lang('Support.invalidStatus');
        }
        if ($filters['category'] !== '' && ! in_array($filters['category'], SupportTicketModel::CATEGORIES, true)) {
            $errors['category'] = lang('Support.categoryRequired');
        }
        if (! in_array($filters['assigned'], ['', 'me', 'none'], true)) {
            $errors['assigned'] = lang('Support.invalidAssigned');
        }
        if ($errors !== []) {
            return ApiResponse::error(lang('Support.invalid'), 422, $errors);
        }
        try {
            $tickets        = model(SupportTicketModel::class);
            $data           = $tickets->listForStaff($this->actorId(), $this->department(), $start, $length, $this->text($input, 'search'), $filters);
            $data['counts'] = $tickets->staffCounts($this->actorId(), $this->department());
        } catch (Throwable $e) {
            return $this->failed('v1/staff/support/tickets', $e, 'Support.loadFailed');
        }

        return ApiResponse::success($data);
    }

    /**
     * POST /staff/support/counts
     * { waiting, mine, overdue }: the new and open tickets the staff member sees, those assigned to them, and the
     * unanswered ones past due; for the sidebar's badge
     * @return ResponseInterface
     */
    public function counts(): ResponseInterface
    {
        try {
            return ApiResponse::success(model(SupportTicketModel::class)->staffCounts($this->actorId(), $this->department()));
        } catch (Throwable $e) {
            return $this->failed('v1/staff/support/counts', $e, 'Support.loadFailed');
        }
    }

    /**
     * POST /staff/support/ticket { public_id }
     * { ticket: {list row's fields, business_id left out, locale, first_response_seconds, resolved_at,
     *   resolved_by_name, closed_at, opened_by_email}, timeline: [{public_id, event_type (M, R, N, S, A, P, D),
     *   event_text, from_value, to_value, author_name, is_staff, created_at}], assignees: [{public_id, full_name,
     *   department_code}], departments: [department_code], sees_all }
     * @return ResponseInterface
     */
    public function show(): ResponseInterface
    {
        return $this->withTicket('v1/staff/support/ticket', 'Support.loadFailed', fn (array $ticket): ResponseInterface => ApiResponse::success($this->detailIfVisible($ticket)));
    }

    /**
     * POST /staff/support/ticket/reply { public_id, message, status? }
     * A reply the client sees; status is what the ticket becomes: W (waiting on the client, the default), O or R.
     * 409 on a closed ticket. 201, the answer show()'s.
     * @return ResponseInterface
     */
    public function reply(): ResponseInterface
    {
        return $this->withTicket('v1/staff/support/ticket/reply', 'Support.saveFailed', function (array $ticket, array $input): ResponseInterface {
            $text   = $this->multiline($input, 'message');
            $status = strtoupper($this->text($input, 'status'));
            $status = $status === '' ? SupportTicketModel::STATUS_WAITING : $status;
            $errors = [];
            if ($error = $this->messageError($text, config(SupportTicket::class)->messageMaxLength)) {
                $errors['message'] = $error;
            }
            if (! in_array($status, self::REPLY_STATUSES, true)) {
                $errors['status'] = lang('Support.invalidReplyStatus');
            }
            if ($errors !== []) {
                return ApiResponse::error(lang('Support.invalid'), 422, $errors);
            }
            if (! model(SupportTicketModel::class)->staffReply($ticket, $text, $status, $this->actorId())) {
                return ApiResponse::error(lang('Support.closed'), 409);
            }
            (new SupportNotices())->toClient($ticket, Notifier::SUPPORT_REPLIED, $this->actorId());

            return ApiResponse::success($this->detailIfVisible($ticket), 201, lang('Support.replied'));
        });
    }

    /**
     * POST /staff/support/ticket/note { public_id, message }
     * A note the client never sees. 201, the answer show()'s.
     * @return ResponseInterface
     */
    public function note(): ResponseInterface
    {
        return $this->withTicket('v1/staff/support/ticket/note', 'Support.saveFailed', function (array $ticket, array $input): ResponseInterface {
            $text = $this->multiline($input, 'message');
            if ($error = $this->messageError($text, config(SupportTicket::class)->noteMaxLength)) {
                return ApiResponse::error($error, 422, ['message' => $error]);
            }
            model(SupportTicketModel::class)->addNote($ticket, $text, $this->actorId());

            return ApiResponse::success($this->detailIfVisible($ticket), 201, lang('Support.noteAdded'));
        });
    }

    /**
     * POST /staff/support/ticket/status { public_id, status }
     * N, O, W, R or C. Resolving or closing tells the business's people on the ticket. The answer is show()'s.
     * @return ResponseInterface
     */
    public function setStatus(): ResponseInterface
    {
        return $this->withTicket('v1/staff/support/ticket/status', 'Support.saveFailed', function (array $ticket, array $input): ResponseInterface {
            $status = strtoupper($this->text($input, 'status'));
            if (! isset(SupportTicketModel::STATUS_NAMES[$status])) {
                return ApiResponse::error(lang('Support.invalidStatus'), 422, ['status' => lang('Support.invalidStatus')]);
            }
            $changed = model(SupportTicketModel::class)->setStatus($ticket, $status, $this->actorId());
            if ($changed && in_array($status, [SupportTicketModel::STATUS_RESOLVED, SupportTicketModel::STATUS_CLOSED], true)) {
                (new SupportNotices())->toClient($ticket, Notifier::SUPPORT_RESOLVED, $this->actorId());
            }

            return ApiResponse::success($this->detailIfVisible($ticket), 200, lang('Support.statusChanged'));
        });
    }

    /**
     * POST /staff/support/ticket/priority { public_id, priority: L|N|H|U }
     * @return ResponseInterface
     */
    public function setPriority(): ResponseInterface
    {
        return $this->withTicket('v1/staff/support/ticket/priority', 'Support.saveFailed', function (array $ticket, array $input): ResponseInterface {
            $priority = strtoupper($this->text($input, 'priority'));
            if (! in_array($priority, SupportTicketModel::PRIORITIES, true)) {
                return ApiResponse::error(lang('Support.invalidPriority'), 422, ['priority' => lang('Support.invalidPriority')]);
            }
            model(SupportTicketModel::class)->setPriority($ticket, $priority, $this->actorId());

            return ApiResponse::success($this->detailIfVisible($ticket), 200, lang('Support.priorityChanged'));
        });
    }

    /**
     * POST /staff/support/ticket/assign { public_id, assignee_public_id }
     * Assign to one of show()'s assignees, or to nobody with an empty assignee_public_id. The assignee is notified,
     * unless they assigned it to themselves. The answer is show()'s.
     * @return ResponseInterface
     */
    public function assign(): ResponseInterface
    {
        return $this->withTicket('v1/staff/support/ticket/assign', 'Support.saveFailed', function (array $ticket, array $input): ResponseInterface {
            $tickets  = model(SupportTicketModel::class);
            $publicId = $this->text($input, 'assignee_public_id');
            $assignee = $publicId === '' ? null : $tickets->assignableId($ticket, $publicId);
            if ($publicId !== '' && $assignee === null) {
                return ApiResponse::error(lang('Support.invalidAssignee'), 422, ['assignee_public_id' => lang('Support.invalidAssignee')]);
            }
            if ($tickets->assign($ticket, $assignee, $this->actorId()) && $assignee !== null) {
                (new SupportNotices())->assigned($ticket, $assignee, $this->actorId());
            }
            return ApiResponse::success($this->detailIfVisible($ticket), 200, lang('Support.assigned'));
        });
    }

    /**
     * POST /staff/support/ticket/transfer { public_id, department_code }
     * Move the ticket to one department (any of Config\SupportTicket::$routing's); its assignee is cleared unless
     * they are of that department or see every ticket. The department is notified. The answer is show()'s, or
     * { moved: true } alone when the one who moved it may no longer see it.
     * @return ResponseInterface
     */
    public function transfer(): ResponseInterface
    {
        return $this->withTicket('v1/staff/support/ticket/transfer', 'Support.saveFailed', function (array $ticket, array $input): ResponseInterface {
            $department = strtoupper($this->text($input, 'department_code'));
            if (! in_array($department, $this->routedDepartments(), true)) {
                return ApiResponse::error(lang('Support.invalidDepartment'), 422, ['department_code' => lang('Support.invalidDepartment')]);
            }
            if (model(SupportTicketModel::class)->transfer($ticket, $department, $this->actorId())) {
                (new SupportNotices())->transferred($ticket, $department, $this->actorId());
            }

            return ApiResponse::success($this->detailIfVisible($ticket), 200, lang('Support.transferred'));
        });
    }

    /**
     * show()'s answer, read again after a change; { moved: true } instead when the change took the ticket out of what the staff member sees
     */
    private function detailIfVisible(array $ticket): array
    {
        $tickets = model(SupportTicketModel::class);
        $fresh   = $tickets->findForStaff($this->actorId(), $this->department(), $ticket['public_id']);
        if ($fresh === null) {
            return ['moved' => true];
        }
        $timeline  = $tickets->staffTimeline($fresh);
        $assignees = $tickets->assignableStaff($fresh);
        unset($fresh['id'], $fresh['business_id'], $fresh['opened_by']);

        return [
            'ticket'      => $fresh,
            'timeline'    => $timeline,
            'assignees'   => $assignees,
            'departments' => $this->routedDepartments(),
            'sees_all'    => $tickets->seesAll($this->department()),
        ];
    }

    /**
     * Every department a ticket may be moved to: those of the routing and those that see every ticket
     * @return list<string>
     */
    private function routedDepartments(): array
    {
        $config = config(SupportTicket::class);
        $codes  = $config->seeAllDepartments;
        foreach ($config->routing as $departments) {
            $codes = array_merge($codes, $departments);
        }
        $codes = array_values(array_unique($codes));
        sort($codes);

        return $codes;
    }

    private function department(): ?string
    {
        if (! $this->departmentRead) {
            $this->department     = model(OtternovaDepartmentModel::class)->codeOfStaff($this->actorId());
            $this->departmentRead = true;
        }

        return $this->department;
    }

    private function messageError(string $text, int $max): ?string
    {
        if ($text === '') {
            return lang('Support.messageRequired');
        }

        return mb_strlen($text, 'UTF-8') > $max ? lang('Support.messageTooLong', [$max]) : null;
    }

    private function multiline(array $input, string $field): string
    {
        $value = $input[$field] ?? null;

        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';
    }

    /**
     * Finds the ticket of the request among those the staff member sees, then answers with $answer
     * @param string                                    $endpoint
     * @param string                                    $failMessage
     * @param callable(array, array): ResponseInterface $answer
     * @return ResponseInterface
     */
    private function withTicket(string $endpoint, string $failMessage, callable $answer): ResponseInterface
    {
        $input = $this->jsonInput();
        if ($input === null) {
            return ApiResponse::error(lang('Support.invalidRequest'), 422);
        }
        try {
            $ticket = model(SupportTicketModel::class)->findForStaff($this->actorId(), $this->department(), $input['public_id'] ?? null);
            if ($ticket === null) {
                return ApiResponse::error(lang('Support.notFound'), 404);
            }

            return $answer($ticket, $input);
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, $failMessage);
        }
    }
}
