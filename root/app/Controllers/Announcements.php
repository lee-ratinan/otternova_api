<?php

namespace App\Controllers;

use App\Libraries\ApiResponse;
use App\Libraries\SubscriptionBilling;
use App\Models\AnnouncementModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\App;
use Throwable;

/**
 * The announcements shown now, for the line at the top of the apps' pages; see App\Models\AnnouncementModel.
 * Each message is in the language of lang (in the query or the body) or else of the request (Accept-Language),
 * English where it has none. Cached.
 */
class Announcements extends BaseController
{
    /**
     * GET /mart/announcements?lang=th, no sign-in needed: for the marketplace's own pages
     * @return ResponseInterface {announcements: [{public_id, message, link_url, starts_at, ends_at}]}
     */
    public function mart(): ResponseInterface
    {
        return $this->liveFor(AnnouncementModel::AUDIENCE_MART, 'v1/mart/announcements');
    }

    /**
     * POST /client/announcements { lang }, behind jwt:C: for the Client app
     * @return ResponseInterface as mart()'s
     */
    public function client(): ResponseInterface
    {
        return $this->liveFor(AnnouncementModel::AUDIENCE_BUSINESS, 'v1/client/announcements');
    }

    private function liveFor(string $audience, string $endpoint): ResponseInterface
    {
        try {
            $live = model(AnnouncementModel::class)->live($audience, $this->language(), SubscriptionBilling::now());
        } catch (Throwable $e) {
            log_message('error', $endpoint . ' failed: ' . $e->getMessage());
            // the line is not worth a failed page: none is shown
            $live = [];
        }

        return ApiResponse::success(['announcements' => $live]);
    }

    /** lang of the query or the body when the apps support it, otherwise the request's negotiated locale */
    private function language(): string
    {
        $lang = $this->request->getGet('lang');
        if (! is_string($lang) && str_contains($this->request->getHeaderLine('Content-Type'), 'json')) {
            $body = json_decode((string) $this->request->getBody(), true);
            $lang = is_array($body) ? ($body['lang'] ?? null) : null;
        }

        return is_string($lang) && in_array($lang, config(App::class)->supportedLocales, true) ? $lang : $this->request->getLocale();
    }
}
