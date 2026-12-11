<?php

namespace App\Controllers;

use App\Libraries\ApiResponse;
use App\Models\NotifyMeModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * The notify_me registrations for the Admin app, behind the jwt:S and department:EXE,CXD filters: who asked on the
 * website to be emailed about something (App\Controllers\NotifyMe). Read only. Every time is UTC.
 */
class NotifyMeAdmin extends BaseController
{
    use BillingRequestTrait;

    /**
     * POST /staff/notify-me { start, length, search, filters: {purpose, is_notified} }
     * One page of the registrations, newest first. search matches the email address.
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $input = $this->jsonInput();
        if ($input === null) {
            return ApiResponse::error(lang('NotifyMe.invalidRequest'), 422);
        }
        [$start, $length] = $this->page($input);
        $filters          = is_array($input['filters'] ?? null) ? $input['filters'] : [];

        // any purpose may be asked for: one no longer in Config\NotifyMe::$purposes can still have registrations
        $purpose  = $this->text($filters, 'purpose');
        $notified = $this->text($filters, 'is_notified');
        if (! in_array($notified, ['', 'Y', 'N'], true)) {
            return ApiResponse::error(lang('NotifyMe.notifiedInvalid'), 422, ['is_notified' => lang('NotifyMe.notifiedInvalid')]);
        }

        try {
            $data = model(NotifyMeModel::class)->listForStaff(
                $start,
                $length,
                $purpose === '' ? null : $purpose,
                $notified === '' ? null : $notified,
                mb_substr($this->text($input, 'search'), 0, 128)
            );
        } catch (Throwable $e) {
            return $this->failed('v1/staff/notify-me', $e, 'NotifyMe.loadFailed');
        }

        return ApiResponse::success($data);
    }

    /**
     * POST /staff/notify-me/purposes
     * Every purpose someone registered for, for the purpose filter
     * @return ResponseInterface
     */
    public function purposes(): ResponseInterface
    {
        try {
            $purposes = model(NotifyMeModel::class)->registeredPurposes();
        } catch (Throwable $e) {
            return $this->failed('v1/staff/notify-me/purposes', $e, 'NotifyMe.loadFailed');
        }

        return ApiResponse::success(['purposes' => $purposes]);
    }
}
