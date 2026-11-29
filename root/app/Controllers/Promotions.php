<?php

namespace App\Controllers;

use App\Libraries\ApiResponse;
use App\Libraries\SubscriptionBilling;
use App\Libraries\UploadedImage;
use App\Models\BusinessPromotionModel;
use App\Models\BusinessWebsiteModel;
use App\Models\SubscriptionMasterModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\ImageUpload as ImageUploadConfig;
use RuntimeException;
use Throwable;

/**
 * The promotion a business shows on its own mart pages (BusinessPromotionModel): a line at the top of the pages, a
 * popup image of 700x500, or both, each in the languages of its web pages, from starts_at until ends_at.
 * The Client app's endpoints are behind the jwt:C filter, for the active owners and managers of the business, which
 * comes in by its business_slug. Starting, changing and adding an image need a plan with PlanLimits::PROMOTION;
 * deleting does not. A business has one at a time: starting another deletes the one it has, with its images.
 * The mart's, GET /mart/promotion, needs no sign-in.
 */
class Promotions extends BaseController
{
    use ManagedBusinessTrait;

    /** listLanguages() */
    protected $helpers = ['list'];

    /**
     * POST /client/promotion { business_slug }
     * { promotion: {public_id, state (S scheduled, L live), starts_at, ends_at, link_url, languages: {code: {line_text,
     *   image_url}}, created_at, updated_at} or null, options: {allowed (the plan has it), plan_code, languages:
     *   [{code, name}] (the web pages', the default first), default_language, line_max_length, link_max_length,
     *   max_days, image: {width, height}} }
     * @return ResponseInterface
     */
    public function show(): ResponseInterface
    {
        $endpoint = 'v1/client/promotion';
        [$business, , $error] = $this->managed($endpoint);
        if ($error !== null) {
            return $error;
        }
        try {
            return ApiResponse::success($this->payload((int) $business['id']));
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Promotion.loadFailed');
        }
    }

    /**
     * POST /client/promotion/save { business_slug, public_id?, replace?, starts_at?, ends_at, link_url?, lines: {code: text} }
     * With public_id (the business's promotion now): changes its times, link and lines; its images stay.
     * Without: starts one. While the business has one already that is refused with 409 (errors.replace), unless
     * replace is true: that one is then deleted, with its images.
     * - starts_at: a time with its offset ("2026-12-01T09:00:00+07:00"); empty is now
     * - ends_at: required, after starts_at and after now, at most MAX_DAYS after starts_at
     * - link_url: an https address or empty
     * - lines: the line in each language of the web pages, at most LINE_MAX_LENGTH; empty ones are none. When any
     *   language has one, the default language must have one too.
     * 403 on a plan without PlanLimits::PROMOTION.
     * @return ResponseInterface As show()'s
     */
    public function save(): ResponseInterface
    {
        $endpoint = 'v1/client/promotion/save';
        [$business, $input, $error] = $this->managed($endpoint);
        if ($error !== null) {
            return $error;
        }
        $businessId = (int) $business['id'];
        $now        = SubscriptionBilling::now();
        $model      = model(BusinessPromotionModel::class);
        try {
            $refusal = $this->planRefusal($businessId);
            if ($refusal !== null) {
                return $refusal;
            }
            [$languages, $default] = $this->languagesOf($businessId);
            $current               = $model->currentOf($businessId, $now);
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Promotion.loadFailed');
        }

        $publicId = $input['public_id'] ?? null;
        if ($publicId !== null && $publicId !== '') {
            if ($current === null || $current['public_id'] !== $publicId) {
                return ApiResponse::error(lang('Promotion.notFound'), 404);
            }
        } elseif ($current !== null && ($input['replace'] ?? false) !== true) {
            return ApiResponse::error(lang('Promotion.replaceFirst'), 409, ['replace' => lang('Promotion.replaceFirst')]);
        }
        $editing = $publicId !== null && $publicId !== '';

        [$fields, $lines, $errors] = $this->checked($input, $languages, $default, $now);
        if ($errors !== []) {
            return ApiResponse::error(lang('Promotion.invalidFields'), 422, $errors);
        }

        try {
            if ($editing) {
                $model->edit($current, $fields, $lines, $this->actorId());
            } else {
                $model->start($businessId, $current, $fields, $lines, $this->actorId());
            }

            return ApiResponse::success($this->payload($businessId), 200, lang($editing ? 'Promotion.saved' : 'Promotion.started'));
        } catch (DatabaseException $e) {
            // another request started one meanwhile: the business has one at a time
            if (str_contains($e->getMessage(), 'business_id') || str_contains($e->getMessage(), 'uq_business_promotion_business')) {
                return ApiResponse::error(lang('Promotion.replaceFirst'), 409, ['replace' => lang('Promotion.replaceFirst')]);
            }

            return $this->failed($endpoint, $e, 'Promotion.saveFailed');
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Promotion.saveFailed');
        }
    }

    /**
     * POST /client/promotion/image-upload, multipart/form-data { business_slug, language_code, image }
     * Makes the image the popup of the promotion in that language: centre-cropped to 7:5 and saved at 700x500, an
     * original smaller than that being refused. A new file name each time; the image it had is deleted. A language
     * other than the default needs the default's image first (409).
     * 403 on a plan without PlanLimits::PROMOTION; 404 when the business has no promotion.
     * @return ResponseInterface As show()'s
     */
    public function imageUpload(): ResponseInterface
    {
        $endpoint = 'v1/client/promotion/image-upload';
        [$business, $input, $error] = $this->managed($endpoint, (array) $this->request->getPost());
        if ($error !== null) {
            return $error;
        }
        $businessId = (int) $business['id'];
        $model      = model(BusinessPromotionModel::class);
        try {
            $refusal = $this->planRefusal($businessId);
            if ($refusal !== null) {
                return $refusal;
            }
            [$languages, $default] = $this->languagesOf($businessId);
            $promotion             = $model->currentOf($businessId, SubscriptionBilling::now());
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Promotion.loadFailed');
        }
        if ($promotion === null) {
            return ApiResponse::error(lang('Promotion.notFound'), 404);
        }
        $language = is_string($input['language_code'] ?? null) ? trim($input['language_code']) : '';
        if (! in_array($language, $languages, true)) {
            return ApiResponse::error(lang('Promotion.invalidLanguage'), 422, ['language_code' => lang('Promotion.invalidLanguage')]);
        }
        if ($language !== $default && ($promotion['languages'][$default]['image_path'] ?? null) === null) {
            return ApiResponse::error(lang('Promotion.defaultImageFirst', [listLanguages()[$default] ?? $default]), 409);
        }

        $file    = $this->request->getFile('image');
        $refusal = UploadedImage::refusal($file);
        if ($refusal !== null) {
            return $refusal;
        }
        $rule   = config(ImageUploadConfig::class)->usedFor[BusinessPromotionModel::USED_FOR];
        $folder = UploadedImage::folderOf(BusinessPromotionModel::USED_FOR);
        $name   = 'promo-' . bin2hex(random_bytes(8)); // a new name each time, so an old one can never point at it
        try {
            $temp = UploadedImage::convertToTemp($file, $rule, $folder, $name);
        } catch (RuntimeException $e) {
            return UploadedImage::conversionRefusal($e, $rule) ?? $this->failed($endpoint, $e, 'Promotion.imageFailed');
        }

        $path   = $folder . $name . '.webp';
        $url    = base_url('image/' . BusinessPromotionModel::USED_FOR . '/' . $name . '.webp');
        $placed = false;
        try {
            $oldUrl = $model->setImage($promotion, $language, $url, $this->actorId(), static function () use ($temp, $path, &$placed): void {
                if (! @rename($temp, $path)) {
                    throw new RuntimeException('Cannot move the promotion image to ' . $path);
                }
                $placed = true;
            });
        } catch (Throwable $e) {
            @unlink($temp);
            if ($placed) {
                @unlink($path);
            }

            return $this->failed($endpoint, $e, 'Promotion.imageFailed');
        }
        $oldPath = BusinessPromotionModel::fileOf($oldUrl);
        if ($oldPath !== null && $oldPath !== $path) {
            @unlink($oldPath);
        }

        try {
            return ApiResponse::success($this->payload($businessId), 200, lang('Promotion.imageUploaded'));
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Promotion.loadFailed');
        }
    }

    /**
     * POST /client/promotion/image-delete { business_slug, language_code }
     * Takes the popup image of that language off and deletes its file; 404 when it has none. The default language's
     * goes last (409 while another language has one).
     * @return ResponseInterface As show()'s
     */
    public function imageDelete(): ResponseInterface
    {
        $endpoint = 'v1/client/promotion/image-delete';
        [$business, $input, $error] = $this->managed($endpoint);
        if ($error !== null) {
            return $error;
        }
        $businessId = (int) $business['id'];
        $model      = model(BusinessPromotionModel::class);
        try {
            [, $default] = $this->languagesOf($businessId);
            $promotion   = $model->currentOf($businessId, SubscriptionBilling::now());
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Promotion.loadFailed');
        }
        $language = is_string($input['language_code'] ?? null) ? trim($input['language_code']) : '';
        if ($promotion === null || ($promotion['languages'][$language]['image_path'] ?? null) === null) {
            return ApiResponse::error(lang('Promotion.noImage'), 404);
        }
        $others = array_filter($promotion['languages'], static fn (array $texts, string $code): bool => $code !== $language && $texts['image_path'] !== null, ARRAY_FILTER_USE_BOTH);
        if ($language === $default && $others !== []) {
            return ApiResponse::error(lang('Promotion.defaultImageLast'), 409);
        }

        try {
            $model->setImage($promotion, $language, null, $this->actorId(), static function () use ($promotion, $language): void {
                $path = BusinessPromotionModel::fileOf($promotion['languages'][$language]['image_path']);
                if ($path !== null && is_file($path) && ! @unlink($path)) {
                    throw new RuntimeException('Cannot delete ' . $path);
                }
            });

            return ApiResponse::success($this->payload($businessId), 200, lang('Promotion.imageDeleted'));
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Promotion.imageFailed');
        }
    }

    /**
     * POST /client/promotion/delete { business_slug, public_id }
     * Deletes the promotion with its texts and images, at once and for good; 404 when it is not the business's
     * @return ResponseInterface As show()'s
     */
    public function delete(): ResponseInterface
    {
        $endpoint = 'v1/client/promotion/delete';
        [$business, $input, $error] = $this->managed($endpoint);
        if ($error !== null) {
            return $error;
        }
        $businessId = (int) $business['id'];
        $model      = model(BusinessPromotionModel::class);
        try {
            $promotion = $model->currentOf($businessId, SubscriptionBilling::now());
            if ($promotion === null || $promotion['public_id'] !== ($input['public_id'] ?? null)) {
                return ApiResponse::error(lang('Promotion.notFound'), 404);
            }
            $model->deletePromotion($promotion, $this->actorId(), 'Deleted promotion ' . $promotion['public_id']);

            return ApiResponse::success($this->payload($businessId), 200, lang('Promotion.deleted'));
        } catch (Throwable $e) {
            return $this->failed($endpoint, $e, 'Promotion.saveFailed');
        }
    }

    /**
     * GET /mart/promotion?business_slug=&lang=, no sign-in needed: the promotion the business's mart pages show now
     * { promotion: {public_id, language, line, link_url, image_url, starts_at, ends_at} or null }: the line and the
     * image in lang when the promotion has them in it, else in the business's default language. Null while it is not
     * shown: before it starts, after it ends, while the business is closed on the mart or on a plan without it.
     * Cached (BusinessPromotionModel::shownOn()).
     * @return ResponseInterface
     */
    public function mart(): ResponseInterface
    {
        $slug = $this->request->getGet('business_slug');
        if (! is_string($slug) || trim($slug) === '') {
            return ApiResponse::error(lang('Mart.slugRequired'), 400);
        }
        $lang = $this->request->getGet('lang');
        $lang = is_string($lang) ? $lang : '';
        try {
            $businessId = service('martCache')->businessIdOf(trim($slug));
            if ($businessId === null) {
                return ApiResponse::error(lang('Mart.businessNotFound'), 404);
            }
            $promotion = model(BusinessPromotionModel::class)->shownOn($businessId, SubscriptionBilling::now());
            if ($promotion === null) {
                return ApiResponse::success(['promotion' => null]);
            }
            [$languages, $default] = $this->languagesOf($businessId);
            $language              = in_array($lang, $languages, true) ? $lang : $default;
            $texts                 = BusinessPromotionModel::inLanguage($promotion, $language, $default);
            if ($texts['line'] === null && $texts['image_url'] === null) {
                return ApiResponse::success(['promotion' => null]);
            }

            return ApiResponse::success(['promotion' => [
                'public_id' => $promotion['public_id'],
                'language'  => $language,
                'line'      => $texts['line'],
                'link_url'  => $texts['line'] === null ? null : $promotion['link_url'],
                'image_url' => $texts['image_url'],
                'starts_at' => $promotion['starts_at'],
                'ends_at'   => $promotion['ends_at'],
            ]]);
        } catch (Throwable $e) {
            log_message('error', 'v1/mart/promotion: {message}', ['message' => $e->getMessage()]);

            // a promotion is not worth a failed page: none is shown
            return ApiResponse::success(['promotion' => null]);
        }
    }

    /**
     * The promotion and its options, as show() describes
     * @param int $businessId
     * @return array
     */
    private function payload(int $businessId): array
    {
        $now                   = SubscriptionBilling::now();
        $promotion             = model(BusinessPromotionModel::class)->currentOf($businessId, $now);
        [$languages, $default] = $this->languagesOf($businessId);
        $plan                  = model(SubscriptionMasterModel::class)->planOfBusiness($businessId)['plan_code'];
        $names                 = listLanguages();
        $rule                  = config(ImageUploadConfig::class)->usedFor[BusinessPromotionModel::USED_FOR];

        return [
            'promotion' => $promotion === null ? null : [
                'public_id'  => $promotion['public_id'],
                'state'      => BusinessPromotionModel::stateOf($promotion, $now),
                'starts_at'  => $promotion['starts_at'],
                'ends_at'    => $promotion['ends_at'],
                'link_url'   => $promotion['link_url'],
                'languages'  => array_map(static fn (array $texts): array => ['line_text' => $texts['line_text'], 'image_url' => $texts['image_path']], $promotion['languages']),
                'created_at' => $promotion['created_at'],
                'updated_at' => $promotion['updated_at'],
            ],
            'options' => [
                'allowed'          => BusinessPromotionModel::planAllows($plan),
                'plan_code'        => $plan,
                'languages'        => array_map(static fn (string $code): array => ['code' => $code, 'name' => $names[$code] ?? $code], $languages),
                'default_language' => $default,
                'line_max_length'  => BusinessPromotionModel::LINE_MAX_LENGTH,
                'link_max_length'  => BusinessPromotionModel::LINK_MAX_LENGTH,
                'max_days'         => BusinessPromotionModel::MAX_DAYS,
                'image'            => ['width' => $rule['width'], 'height' => $rule['height']],
            ],
        ];
    }

    /**
     * The checked fields of save()
     * @param array        $input
     * @param list<string> $languages The web pages' languages
     * @param string       $default
     * @param string       $now       UTC
     * @return array{0: array, 1: array<string, string>, 2: array<string, string>} [fields, lines, errors]
     */
    private function checked(array $input, array $languages, string $default, string $now): array
    {
        $text     = static fn (string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $start    = $text('starts_at');
        $end      = $text('ends_at');
        $link     = $text('link_url');
        $startsAt = $start === '' ? $now : SubscriptionBilling::parseTime($start);
        $endsAt   = $end === '' ? null : SubscriptionBilling::parseTime($end);
        $errors   = [];
        if ($startsAt === null) {
            $errors['starts_at'] = lang('Promotion.invalidTime');
        }
        if ($endsAt === null) {
            $errors['ends_at'] = lang($end === '' ? 'Promotion.endRequired' : 'Promotion.invalidTime');
        } elseif ($startsAt !== null && $endsAt <= $startsAt) {
            $errors['ends_at'] = lang('Promotion.endBeforeStart');
        } elseif ($endsAt <= $now) {
            $errors['ends_at'] = lang('Promotion.endInPast');
        } elseif ($startsAt !== null && strtotime($endsAt . ' UTC') - strtotime($startsAt . ' UTC') > BusinessPromotionModel::MAX_DAYS * 86400) {
            $errors['ends_at'] = lang('Promotion.tooLong', [BusinessPromotionModel::MAX_DAYS]);
        }
        if ($link !== '' && ! self::isHttpsUrl($link)) {
            $errors['link_url'] = lang('Promotion.invalidLink', [BusinessPromotionModel::LINK_MAX_LENGTH]);
        }

        $lines = [];
        $given = $input['lines'] ?? [];
        if (! is_array($given) || ($given !== [] && array_is_list($given))) {
            $errors['lines'] = lang('Promotion.invalidLines');
            $given           = [];
        }
        foreach ($given as $language => $line) {
            $line = is_string($line) ? trim((string) preg_replace('/\s+/u', ' ', $line)) : '';
            if ($line === '') {
                continue; // a language left empty in the form
            }
            $field = 'lines.' . $language;
            if (! in_array((string) $language, $languages, true)) {
                $errors[$field] = lang('Promotion.invalidLanguage');
            } elseif (! mb_check_encoding($line, 'UTF-8') || mb_strlen($line, 'UTF-8') > BusinessPromotionModel::LINE_MAX_LENGTH) {
                $errors[$field] = lang('Promotion.lineTooLong', [BusinessPromotionModel::LINE_MAX_LENGTH]);
            } else {
                $lines[(string) $language] = $line;
            }
        }
        $defaultField = 'lines.' . $default;
        if ($lines !== [] && ! isset($lines[$default]) && ! isset($errors[$defaultField])) {
            $errors[$defaultField] = lang('Promotion.defaultLineRequired', [listLanguages()[$default] ?? $default]);
        }

        return [['starts_at' => $startsAt, 'ends_at' => $endsAt, 'link_url' => $link === '' ? null : $link], $lines, $errors];
    }

    /**
     * The languages of the business's web pages, the default first; every language when it has set none, as the
     * mart then shows its pages in any (MartCatalogModel::languageOf())
     * @param int $businessId
     * @return array{0: list<string>, 1: string} [codes, default]
     */
    private function languagesOf(int $businessId): array
    {
        $codes = array_column(model(BusinessWebsiteModel::class)->languagesOf($businessId), 'language_code');
        if ($codes === []) {
            $codes = array_keys(listLanguages());
        }

        return [$codes, $codes[0]];
    }

    /** The 403 for a business whose plan has no promotion, or null */
    private function planRefusal(int $businessId): ?ResponseInterface
    {
        $plan = model(SubscriptionMasterModel::class)->planOfBusiness($businessId)['plan_code'];

        return BusinessPromotionModel::planAllows($plan) ? null : ApiResponse::error(lang('Promotion.notOnPlan', [ucfirst($plan)]), 403);
    }

    /** Whether a link is an https address with a host, within LINK_MAX_LENGTH */
    private static function isHttpsUrl(string $link): bool
    {
        return strlen($link) <= BusinessPromotionModel::LINK_MAX_LENGTH
            && filter_var($link, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($link, PHP_URL_SCHEME)) === 'https'
            && (string) parse_url($link, PHP_URL_HOST) !== '';
    }

    /**
     * The business of the request when the client manages it, with the request's fields
     * @param string     $endpoint
     * @param array|null $input    The fields, when not the JSON body (a multipart one)
     * @return array{0: array|null, 1: array, 2: ResponseInterface|null} [business, input, null] or [null, [], error]
     */
    private function managed(string $endpoint, ?array $input = null): array
    {
        $input ??= $this->jsonInput();
        if ($input === null) {
            return [null, [], ApiResponse::error(lang('Promotion.invalidRequest'), 422)];
        }
        [$business, $error] = $this->managedBusinessBySlug($input, $endpoint, 'Promotion');

        return $error === null ? [$business, $input, null] : [null, [], $error];
    }

    /**
     * auth_master.id of the signed-in account, for log_activity.changed_by_acc
     * @return int
     */
    private function actorId(): int
    {
        return (int) service('authContext')->account()['id'];
    }

    /**
     * The JSON body as an array: an empty body counts as {}, and anything that is not a JSON object is null
     * @return array|null
     */
    private function jsonInput(): ?array
    {
        if (trim((string) $this->request->getBody()) === '') {
            return [];
        }
        try {
            $input = $this->request->getJSON(true);
        } catch (HTTPException) {
            return null;
        }

        return is_array($input) && ($input === [] || ! array_is_list($input)) ? $input : null;
    }

    private function failed(string $endpoint, Throwable $e, string $message): ResponseInterface
    {
        log_message('error', $endpoint . ': {message}', ['message' => $e->getMessage()]);

        return ApiResponse::error(lang($message), 500);
    }
}
