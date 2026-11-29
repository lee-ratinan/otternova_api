<?php

namespace App\Controllers;

use App\Libraries\ApiResponse;
use App\Models\BusinessInternalNoteModel;
use App\Models\BusinessMasterModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * The Admin app's internal notes on a business (App\Models\BusinessInternalNoteModel): any staff member who sees the
 * business reads them and adds one; only the staff member who wrote a note changes it. The business never sees them.
 */
class BusinessNoteAdmin extends BaseController
{
    use BillingRequestTrait;

    /** The longest note_message */
    public const MESSAGE_MAX_LENGTH = 5000;

    /**
     * POST /staff/businesses/notes { business_slug }
     * Every note of the business, newest first, with is_mine for the ones the signed-in staff member may change
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $input = $this->jsonInput();
        if ($input === null) {
            return ApiResponse::error(lang('BusinessNote.invalidRequest'), 422);
        }
        try {
            $businessId = $this->businessId($this->text($input, 'business_slug'));
            if ($businessId === null) {
                return ApiResponse::error(lang('BusinessNote.businessNotFound'), 404);
            }
            $rows = model(BusinessInternalNoteModel::class)->listOf($businessId, $this->actorId());
        } catch (Throwable $e) {
            return $this->failed('v1/staff/businesses/notes', $e, 'BusinessNote.loadFailed');
        }

        return ApiResponse::success($rows);
    }

    /**
     * POST /staff/businesses/notes/add { business_slug, message }
     * { public_id }
     * @return ResponseInterface
     */
    public function add(): ResponseInterface
    {
        $input = $this->jsonInput();
        if ($input === null) {
            return ApiResponse::error(lang('BusinessNote.invalidRequest'), 422);
        }
        $message = $this->message($input);
        if ($error = $this->messageError($message)) {
            return ApiResponse::error($error, 422, ['message' => $error]);
        }
        try {
            $businessId = $this->businessId($this->text($input, 'business_slug'));
            if ($businessId === null) {
                return ApiResponse::error(lang('BusinessNote.businessNotFound'), 404);
            }
            $publicId = model(BusinessInternalNoteModel::class)->add($businessId, $message, $this->actorId());
        } catch (Throwable $e) {
            return $this->failed('v1/staff/businesses/notes/add', $e, 'BusinessNote.saveFailed');
        }

        return ApiResponse::success(['public_id' => $publicId], 201, lang('BusinessNote.added'));
    }

    /**
     * POST /staff/businesses/notes/edit { public_id, message }
     * Only by the staff member who wrote the note: 403 for anyone else
     * { public_id }
     * @return ResponseInterface
     */
    public function edit(): ResponseInterface
    {
        $input = $this->jsonInput();
        if ($input === null) {
            return ApiResponse::error(lang('BusinessNote.invalidRequest'), 422);
        }
        $message = $this->message($input);
        try {
            $model = model(BusinessInternalNoteModel::class);
            $note  = $model->findByPublicId($input['public_id'] ?? null);
            if ($note === null) {
                return ApiResponse::error(lang('BusinessNote.notFound'), 404);
            }
            if ($note['created_by'] === null || (int) $note['created_by'] !== $this->actorId()) {
                return ApiResponse::error(lang('BusinessNote.notOwner'), 403);
            }
            if ($error = $this->messageError($message)) {
                return ApiResponse::error($error, 422, ['message' => $error]);
            }
            $model->edit($note, $message, $this->actorId());
        } catch (Throwable $e) {
            return $this->failed('v1/staff/businesses/notes/edit', $e, 'BusinessNote.saveFailed');
        }

        return ApiResponse::success(['public_id' => $note['public_id']], 200, lang('BusinessNote.edited'));
    }

    /**
     * business_master.id by its slug; null when there is no such business
     */
    private function businessId(string $slug): ?int
    {
        if ($slug === '') {
            return null;
        }
        $business = model(BusinessMasterModel::class)->select('id')->where('business_slug', $slug)->first();

        return $business === null ? null : (int) $business['id'];
    }

    /**
     * The message, trimmed with its line breaks as \n; '' when it is not a UTF-8 string
     */
    private function message(array $input): string
    {
        $value = $input['message'] ?? null;

        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';
    }

    /**
     * What is wrong with the message, or null
     */
    private function messageError(string $message): ?string
    {
        if ($message === '') {
            return lang('BusinessNote.messageRequired');
        }

        return mb_strlen($message, 'UTF-8') > self::MESSAGE_MAX_LENGTH ? lang('BusinessNote.messageTooLong', [self::MESSAGE_MAX_LENGTH]) : null;
    }
}
