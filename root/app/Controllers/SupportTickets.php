<?php

namespace App\Controllers;

use App\Libraries\ApiResponse;
use App\Libraries\SupportNotices;
use App\Models\SubscriptionMasterModel;
use App\Models\SupportTicketModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\App;
use Config\SupportTicket;
use Throwable;

/**
 * The support tickets of a business in the Client app (App\Models\SupportTicketModel): behind the jwt:C filter, for
 * any of the business's active people (owners, managers and employees alike), who all see every ticket of the
 * business. The business comes in by its business_slug, tickets by their public_id; every time is UTC.
 *
 * The client never sees the staff's notes, who handles a ticket, its priority or department, nor when a reply is
 * due; the staff are shown as Otternova Support. Notifications are in-app only (App\Libraries\SupportNotices).
 */
class SupportTickets extends BaseController
{
    use BillingRequestTrait;
    use ManagedBusinessTrait;

    private const LANG = 'Support';

    /**
     * POST /client/support/tickets { business_slug, start, length, search, filters: {status} }
     * One page of the business's tickets, the latest activity first. status: N, O, W, R or C; every ticket when left
     * out. search matches the subject and the reference.
     * { records_total, records_filtered, rows: [{public_id, reference, subject, category, ticket_status,
     *   opened_by_name, last_client_at, last_staff_at, created_at, updated_at}], waiting_count }
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $endpoint = 'v1/client/support/tickets';
        [$business, $input, $error] = $this->business($endpoint);
        if ($error !== null) {
            return $error;
        }
        [$start, $length] = $this->page($input);
        $filters          = is_array($input['filters'] ?? null) ? $input['filters'] : [];
        $status           = strtoupper($this->text($filters, 'status'));
        if ($status !== '' && ! isset(SupportTicketModel::STATUS_NAMES[$status])) {
            return ApiResponse::error(lang('Support.invalidStatus'), 422, ['status' => lang('Support.invalidStatus')]);
        }
        $tickets = model(SupportTicketModel::class);
        try {
            $data = $tickets->listForBusiness((int) $business['id'], $start, $length, $this->text($input, 'search'), $status === '' ? null : $status);
            $data['waiting_count'] = $tickets->waitingCount((int) $business['id']);
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Support.loadFailed');
        }

        return ApiResponse::success($data);
    }

    /**
     * POST /client/support/waiting-count { business_slug }
     * { waiting_count }: the tickets waiting on the business's answer, for the badge
     * @return ResponseInterface
     */
    public function waitingCount(): ResponseInterface
    {
        $endpoint = 'v1/client/support/waiting-count';
        [$business, , $error] = $this->business($endpoint);
        if ($error !== null) {
            return $error;
        }
        try {
            return ApiResponse::success(['waiting_count' => model(SupportTicketModel::class)->waitingCount((int) $business['id'])]);
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Support.loadFailed');
        }
    }

    /**
     * POST /client/support/ticket/create { business_slug, subject, category, message, locale }
     * Open a ticket. category: B, A, O, M, T, Q, F or X. locale: the language the client writes in. 201,
     * { ticket, timeline } as show()'s.
     * @return ResponseInterface
     */
    public function create(): ResponseInterface
    {
        $endpoint = 'v1/client/support/ticket/create';
        [$business, $input, $error] = $this->business($endpoint);
        if ($error !== null) {
            return $error;
        }
        $config = config(SupportTicket::class);
        $fields = [
            'subject'  => $this->text($input, 'subject'),
            'category' => strtoupper($this->text($input, 'category')),
            'message'  => $this->multiline($input, 'message'),
            'locale'   => $this->text($input, 'locale'),
        ];
        $errors = [];
        if ($fields['subject'] === '') {
            $errors['subject'] = lang('Support.subjectRequired');
        } elseif (mb_strlen($fields['subject'], 'UTF-8') > $config->subjectMaxLength) {
            $errors['subject'] = lang('Support.subjectTooLong', [$config->subjectMaxLength]);
        }
        if (! in_array($fields['category'], SupportTicketModel::CATEGORIES, true)) {
            $errors['category'] = lang('Support.categoryRequired');
        }
        if ($error = $this->messageError($fields['message'], $config->messageMaxLength)) {
            $errors['message'] = $error;
        }
        if (! in_array($fields['locale'], config(App::class)->supportedLocales, true)) {
            $errors['locale'] = lang('Support.localeInvalid');
        }
        if ($errors !== []) {
            return ApiResponse::error(lang('Support.invalid'), 422, $errors);
        }
        try {
            $plan    = model(SubscriptionMasterModel::class)->planOfBusiness((int) $business['id'])['plan_code'];
            $tickets = model(SupportTicketModel::class);
            $opened  = $tickets->openTicket((int) $business['id'], $this->actorId(), $fields, $plan);
            $ticket  = $tickets->findForBusiness((int) $business['id'], $opened['public_id']);
            (new SupportNotices())->opened($ticket + ['department_code' => null], $this->actorId());

            return ApiResponse::success($this->detail($ticket), 201, lang('Support.opened'));
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Support.saveFailed');
        }
    }

    /**
     * POST /client/support/ticket { business_slug, public_id }
     * { ticket: {public_id, reference, subject, category, ticket_status, locale, opened_by_name, resolved_at,
     *   closed_at, created_at, updated_at}, timeline: [{public_id, event_type (M message, R Otternova's reply,
     *   S status), event_text, from_status, to_status, author_name (null for Otternova), is_staff, is_own,
     *   created_at}] (oldest first), can_reply }
     * @return ResponseInterface
     */
    public function show(): ResponseInterface
    {
        return $this->withTicket('v1/client/support/ticket', 'Support.loadFailed', fn (array $ticket): ResponseInterface => ApiResponse::success($this->detail($ticket)));
    }

    /**
     * POST /client/support/ticket/reply { business_slug, public_id, message }
     * Write on a ticket that is not closed; one waiting on the business or resolved goes back to Otternova. 409 on a
     * closed ticket: a new ticket is opened instead. The answer is show()'s.
     * @return ResponseInterface
     */
    public function reply(): ResponseInterface
    {
        return $this->withTicket('v1/client/support/ticket/reply', 'Support.saveFailed', function (array $ticket, array $input): ResponseInterface {
            $text = $this->multiline($input, 'message');
            if ($error = $this->messageError($text, config(SupportTicket::class)->messageMaxLength)) {
                return ApiResponse::error($error, 422, ['message' => $error]);
            }
            $tickets = model(SupportTicketModel::class);
            if ($tickets->clientReply($ticket, $text, $this->actorId()) === null) {
                return ApiResponse::error(lang('Support.closed'), 409);
            }
            $stored = $tickets->find($ticket['id']);
            (new SupportNotices())->clientReplied($ticket + ['department_code' => $stored['department_code']],
                $stored['assigned_to'] === null ? null : (int) $stored['assigned_to'], $this->actorId());

            return ApiResponse::success($this->detail($ticket), 201, lang('Support.replied'));
        });
    }

    /**
     * POST /client/support/ticket/resolve { business_slug, public_id }
     * The business says the ticket is solved: it becomes resolved, and a later message opens it again. 409 on a
     * closed one. The answer is show()'s.
     * @return ResponseInterface
     */
    public function resolve(): ResponseInterface
    {
        return $this->withTicket('v1/client/support/ticket/resolve', 'Support.saveFailed', function (array $ticket): ResponseInterface {
            if ($ticket['ticket_status'] === SupportTicketModel::STATUS_CLOSED) {
                return ApiResponse::error(lang('Support.closed'), 409);
            }
            model(SupportTicketModel::class)->setStatus($ticket, SupportTicketModel::STATUS_RESOLVED, $this->actorId());

            return ApiResponse::success($this->detail($ticket), 200, lang('Support.resolvedByClient'));
        });
    }

    /**
     * show()'s answer, read again after a change
     * @param array $ticket From SupportTicketModel::findForBusiness()
     * @return array{ticket: array, timeline: list<array>, can_reply: bool}
     */
    private function detail(array $ticket): array
    {
        $tickets  = model(SupportTicketModel::class);
        $fresh    = $tickets->findForBusiness($ticket['business_id'], $ticket['public_id']) ?? $ticket;
        $timeline = $tickets->clientTimeline($fresh, $this->actorId());
        unset($fresh['id'], $fresh['business_id']);

        return ['ticket' => $fresh, 'timeline' => $timeline, 'can_reply' => $fresh['ticket_status'] !== SupportTicketModel::STATUS_CLOSED];
    }

    /**
     * A message's error, or null when it is fine
     */
    private function messageError(string $text, int $max): ?string
    {
        if ($text === '') {
            return lang('Support.messageRequired');
        }

        return mb_strlen($text, 'UTF-8') > $max ? lang('Support.messageTooLong', [$max]) : null;
    }

    /**
     * A multi-line text from the body, trimmed, with its line breaks as \n; '' when it is anything else
     */
    private function multiline(array $input, string $field): string
    {
        $value = $input[$field] ?? null;

        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';
    }

    /**
     * Finds the ticket of the request within its business, then answers with $answer
     * @param string                                    $endpoint
     * @param string                                    $failMessage Language key
     * @param callable(array, array): ResponseInterface $answer      Given the ticket and the body
     * @return ResponseInterface
     */
    private function withTicket(string $endpoint, string $failMessage, callable $answer): ResponseInterface
    {
        [$business, $input, $error] = $this->business($endpoint);
        if ($error !== null) {
            return $error;
        }
        try {
            $ticket = model(SupportTicketModel::class)->findForBusiness((int) $business['id'], $input['public_id'] ?? null);
            if ($ticket === null) {
                return ApiResponse::error(lang('Support.notFound'), 404);
            }

            return $answer($ticket, $input);
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, $failMessage);
        }
    }

    /**
     * The business of the request, when the signed-in client is one of its active people
     * @return array{0: array|null, 1: array, 2: ResponseInterface|null}
     */
    private function business(string $endpoint): array
    {
        $input = $this->jsonInput();
        if ($input === null) {
            return [null, [], ApiResponse::error(lang('Support.invalidRequest'), 422)];
        }
        [$business, $error] = $this->managedBusinessBySlug($input, $endpoint, self::LANG, self::ALL_ROLES);

        return $error === null ? [$business, $input, null] : [null, [], $error];
    }
}
