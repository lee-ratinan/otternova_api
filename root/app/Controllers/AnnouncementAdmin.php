<?php

namespace App\Controllers;

use App\Libraries\ApiResponse;
use App\Libraries\SubscriptionBilling;
use App\Models\AnnouncementModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\App;
use Throwable;

/**
 * The announcements for the Admin app (App\Models\AnnouncementModel), behind jwt:S and department:EXE,CXD.
 * An announcement is a one-line message at the top of the marketplace's own pages (audience M) or of the Client
 * app (B), in every language the apps support, en-US being required. Every time is UTC; times in the body carry
 * their offset ("2026-12-01T00:00:00+07:00").
 */
class AnnouncementAdmin extends BaseController
{
    use BillingRequestTrait;

    /** What a save may leave it as: a draft, published (shown in its time window) or withdrawn */
    private const SAVE_STATUSES = [AnnouncementModel::STATUS_DRAFT, AnnouncementModel::STATUS_PUBLISHED, AnnouncementModel::STATUS_WITHDRAWN];

    /**
     * POST /staff/announcements
     * Every announcement, the latest to start first
     * @return ResponseInterface {rows: [{public_id, audience, status, state (D, S, L, E, W), starts_at, ends_at,
     *   link_url, message (en-US), languages, created_at, updated_at, updated_by}]}
     */
    public function list(): ResponseInterface
    {
        try {
            $rows = model(AnnouncementModel::class)->listForStaff(SubscriptionBilling::now());
        } catch (Throwable $e) {
            return $this->failed('v1/staff/announcements', $e, 'Announcement.loadFailed');
        }

        return ApiResponse::success(['rows' => $rows]);
    }

    /**
     * POST /staff/announcements/one { public_id }
     * @return ResponseInterface {announcement: {public_id, audience, status, state, starts_at, ends_at, link_url,
     *   created_at, updated_at, messages: {language_code: message}}}
     */
    public function one(): ResponseInterface
    {
        $input = $this->jsonInput() ?? [];
        try {
            $announcement = model(AnnouncementModel::class)->oneForStaff($this->text($input, 'public_id'), SubscriptionBilling::now());
        } catch (Throwable $e) {
            return $this->failed('v1/staff/announcements/one', $e, 'Announcement.loadFailed');
        }
        if ($announcement === null) {
            return ApiResponse::error(lang('Announcement.notFound'), 404);
        }

        return ApiResponse::success(['announcement' => $announcement]);
    }

    /**
     * POST /staff/announcements/save { public_id?, audience: M|B, status: D|P|W, starts_at, ends_at, link_url,
     *   messages: {language_code: message} }
     * Creates one (no public_id) or changes it, at any time. starts_at empty is now; ends_at empty is until it is
     * withdrawn, otherwise after starts_at. link_url is an https address or empty. messages must have en-US; a
     * language left empty is not shown in that language (English is). Saving a withdrawn one as P publishes it again.
     * @return ResponseInterface {public_id}
     */
    public function save(): ResponseInterface
    {
        $input = $this->jsonInput();
        if ($input === null) {
            return ApiResponse::error(lang('Announcement.invalidRequest'), 422);
        }
        $model    = model(AnnouncementModel::class);
        $publicId = $this->text($input, 'public_id');
        $existing = null;
        if ($publicId !== '') {
            $existing = $model->findByPublicId($publicId);
            if ($existing === null) {
                return ApiResponse::error(lang('Announcement.notFound'), 404);
            }
        }

        $audience = $this->text($input, 'audience');
        $status   = strtoupper($this->text($input, 'status'));
        $start    = $this->text($input, 'starts_at');
        $end      = $this->text($input, 'ends_at');
        $startsAt = $start === '' ? SubscriptionBilling::now() : SubscriptionBilling::parseTime($start);
        $endsAt   = $end === '' ? null : SubscriptionBilling::parseTime($end);
        $link     = $this->text($input, 'link_url');

        $errors = [];
        if (! in_array($audience, AnnouncementModel::AUDIENCES, true)) {
            $errors['audience'] = lang('Announcement.invalidAudience');
        }
        if (! in_array($status, self::SAVE_STATUSES, true)) {
            $errors['status'] = lang('Announcement.invalidStatus');
        }
        if ($startsAt === null) {
            $errors['starts_at'] = lang('Announcement.invalidTime');
        }
        if ($end !== '' && $endsAt === null) {
            $errors['ends_at'] = lang('Announcement.invalidTime');
        } elseif ($endsAt !== null && $startsAt !== null && $endsAt <= $startsAt) {
            $errors['ends_at'] = lang('Announcement.endBeforeStart');
        }
        if ($link !== '' && ! self::isHttpsUrl($link)) {
            $errors['link_url'] = lang('Announcement.invalidLink', [AnnouncementModel::LINK_MAX_LENGTH]);
        }
        [$messages, $messageErrors] = $this->messages($input['messages'] ?? null);
        $errors += $messageErrors;
        if ($errors !== []) {
            return ApiResponse::error(lang('Announcement.invalidFields'), 422, $errors);
        }

        try {
            $publicId = $model->saveAnnouncement($existing, [
                'audience'  => $audience,
                'status'    => $status,
                'starts_at' => $startsAt,
                'ends_at'   => $endsAt,
                'link_url'  => $link === '' ? null : $link,
            ], $messages, $this->actorId());
        } catch (Throwable $e) {
            return $this->failed('v1/staff/announcements/save', $e, 'Announcement.saveFailed');
        }

        $message = [AnnouncementModel::STATUS_PUBLISHED => 'Announcement.published', AnnouncementModel::STATUS_WITHDRAWN => 'Announcement.withdrawn'][$status] ?? 'Announcement.saved';

        return ApiResponse::success(['public_id' => $publicId], 200, lang($message));
    }

    /**
     * POST /staff/announcements/withdraw { public_id }
     * Stops showing a published one at once (409 for one that is not published)
     * @return ResponseInterface
     */
    public function withdraw(): ResponseInterface
    {
        return $this->withAnnouncement('v1/staff/announcements/withdraw', static function (AnnouncementModel $model, array $row, int $actorId): ResponseInterface {
            if ($row['status'] !== AnnouncementModel::STATUS_PUBLISHED) {
                return ApiResponse::error(lang('Announcement.notPublished'), 409);
            }
            $model->withdraw($row, $actorId);

            return ApiResponse::success(null, 200, lang('Announcement.withdrawn'));
        });
    }

    /**
     * POST /staff/announcements/delete { public_id }
     * Deletes a draft or a withdrawn one; a published one is withdrawn first (409)
     * @return ResponseInterface
     */
    public function delete(): ResponseInterface
    {
        return $this->withAnnouncement('v1/staff/announcements/delete', static function (AnnouncementModel $model, array $row, int $actorId): ResponseInterface {
            if ($row['status'] === AnnouncementModel::STATUS_PUBLISHED) {
                return ApiResponse::error(lang('Announcement.withdrawFirst'), 409);
            }
            $model->deleteAnnouncement($row, $actorId);

            return ApiResponse::success(null, 200, lang('Announcement.deleted'));
        });
    }

    /**
     * Run $work on the announcement of the body's public_id; 404 when there is none
     * @param string                                              $endpoint
     * @param callable(AnnouncementModel, array, int): ResponseInterface $work
     * @return ResponseInterface
     */
    private function withAnnouncement(string $endpoint, callable $work): ResponseInterface
    {
        $input = $this->jsonInput() ?? [];
        $model = model(AnnouncementModel::class);
        try {
            $row = $model->findByPublicId($this->text($input, 'public_id'));
            if ($row === null) {
                return ApiResponse::error(lang('Announcement.notFound'), 404);
            }

            return $work($model, $row, $this->actorId());
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Announcement.saveFailed');
        }
    }

    /**
     * The messages of the body, checked: each on one line (line breaks become spaces), in a language the apps support
     * @param mixed $messages {language_code: message}
     * @return array{array<string, string>, array<string, string>} messages, errors
     */
    private function messages(mixed $messages): array
    {
        $supported = config(App::class)->supportedLocales;
        $checked   = [];
        $errors    = [];
        foreach (is_array($messages) ? $messages : [] as $language => $message) {
            $text = is_string($message) ? trim((string) preg_replace('/\s+/u', ' ', $message)) : '';
            if ($text === '') {
                continue; // a language left empty in the form
            }
            $field = 'messages.' . $language;
            if (! in_array($language, $supported, true)) {
                $errors[$field] = lang('Announcement.unknownLanguage');
            } elseif (! mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > AnnouncementModel::MESSAGE_MAX_LENGTH) {
                $errors[$field] = lang('Announcement.messageTooLong', [AnnouncementModel::MESSAGE_MAX_LENGTH]);
            } else {
                $checked[$language] = $text;
            }
        }
        $english = 'messages.' . AnnouncementModel::FALLBACK_LOCALE;
        if (! isset($checked[AnnouncementModel::FALLBACK_LOCALE]) && ! isset($errors[$english])) {
            $errors[$english] = lang('Announcement.englishRequired');
        }

        return [$checked, $errors];
    }

    /**
     * Whether a link is an https address with a host, within LINK_MAX_LENGTH
     * @param string $link
     * @return bool
     */
    private static function isHttpsUrl(string $link): bool
    {
        return strlen($link) <= AnnouncementModel::LINK_MAX_LENGTH
            && filter_var($link, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($link, PHP_URL_SCHEME)) === 'https'
            && (string) parse_url($link, PHP_URL_HOST) !== '';
    }
}
