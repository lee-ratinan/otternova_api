<?php

namespace App\Controllers;

use App\Libraries\AfterResponse;
use App\Libraries\ApiResponse;
use App\Libraries\EmailService;
use App\Models\SalesOrderModel;
use App\Libraries\OrderMailer;
use App\Libraries\BookingWindow;
use App\Libraries\MartAddress;
use App\Libraries\MartCache;
use App\Models\ArtifactMasterModel;
use App\Models\BusinessMasterModel;
use App\Models\BusinessSearchModel;
use App\Models\MartCatalogModel;
use App\Models\MartOrderModel;
use App\Models\OrderHistoryAccessModel;
use App\Models\OrderRefusedException;
use App\Models\MartSessionModel;
use App\Models\MartSlotModel;
use App\Libraries\WebpagePreview;
use App\Models\SubscriptionMasterModel;
use App\Models\WebpageMasterModel;
use Config\PlanLimits;
use Config\WebpageDesigns;
use CodeIgniter\I18n\Time;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Mart as MartConfig;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use RuntimeException;
use DomainException;

/**
 * The public pages of a business on the marketplace (otternova_mart): no sign-in needed, as the visitors are anyone.
 * GET only, every one with business_slug and lang in the query string; lang is a language_code, and the answer is in
 * the business's website language nearest to it (MartCatalogModel::languageOf()), named in the answer's "language".
 * Answers come from the cache (App\Libraries\MartCache) when they can; App\Filters\MartCacheRefresh clears the
 * business's when the Client app changes it.
 * - /mart/site:      the business and how its pages look
 * - /mart/webpage:   a page the business designed itself, when published (or with a preview token)
 * - /mart/design:    a section design with sample texts, for picking one (never cached)
 * - /mart/artifacts: product cards, by public_ids, category or type
 * - /mart/artifact:  one product or service with its variants, options, images and reviews
 * - /mart/slots:     the times an appointment may be booked at, on one day (never cached)
 * - /mart/sessions:  the sessions of a group service that may be booked (never cached)
 * The checkout, never cached (App\Models\MartOrderModel):
 * - POST /mart/quote: what a cart costs now, and the shipping and payment methods it may have
 * - POST /mart/order: place an order
 * - GET  /mart/order: an order, for its customer
 * - POST /mart/order/lookup: an order, for its customer who gives its number with its email address or telephone
 * The order history of a customer at the business, by their email address (App\Models\OrderHistoryAccessModel):
 * - POST /mart/order-history/request: email a link into it, when there are orders
 * - POST /mart/order-history/open:    the link's token for a session
 * - POST /mart/order-history:         the orders, for a session
 * - POST /mart/order-history/close:   end the session
 */
class Mart extends BaseController
{
    use OrderInputTrait;

    /** The slip types accepted, by the type detected from the content, and the extension they are saved with */
    private const SLIP_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    /** listLanguages() */
    protected $helpers = ['list'];

    /** A public_id: CHAR(12), see PublicIdTrait */
    private const PUBLIC_ID_PATTERN = '/^[0-9A-Za-z_-]{1,12}$/';

    /**
     * GET /mart/site?business_slug=&lang=
     * { language, languages: [{code, name}], business: {slug, name, slogan (in the language, or null), description, country_code, currency_code,
     *   contact: {...}, social_links: [{platform, name, url}] (in order), audience: {...}, charges: {...},
     *   offers_services (has a service to book), booking: {horizon_days, notice_unit, notice_value, notice_time},
     *   cancellation: {notice_unit, notice_value, notice_time, late_allowed, late_fee: {value, unit}, no_show_fee: {value, unit}},
     *   shows_staff (has a staff page, see staff()), rating: {average, count, breakdown}}, theme: {colors: {...}, fonts: {heading,
     *   nav, default: {name, query} or null}, google_fonts_url, logo: {url, shape} or null}, meta: {title, description,
     *   keywords}, hero: {badge, headline, paragraph},
     *   terms: {staff: {one, other}, participant: {one, other}} (each the business's word or null), featured: {best_sellers, trending, highest_rated: [card]},
     *   categories: [{public_id, name, artifact_count}], stores: [{public_id, name, type, phone_number, address..., google_maps_url}] }
     * A card is as in /mart/artifacts.
     * @return ResponseInterface
     */
    public function site(): ResponseInterface
    {
        return $this->answer('v1/mart/site', function (int $businessId, string $lang): ResponseInterface {
            $data = service('martCache')->remember($businessId, 'site', [$lang], function () use ($businessId, $lang): array {
                $catalog              = model(MartCatalogModel::class);
                [$language, $rows]    = $catalog->languageOf($businessId, $lang);
                $business             = model(BusinessMasterModel::class)->find($businessId);

                return $catalog->site($business, $language, $rows);
            });

            return ApiResponse::success($data);
        });
    }

    /**
     * GET /mart/search?q=&lang=&page=
     * The businesses of the marketplace whose name (in any language it is named in) or tags hold every word of q
     * (App\Models\BusinessSearchModel), best matches first, a page at a time; names in lang when the business has one.
     * Cached by MartCache::rememberSearch() for Config\Mart::$searchCacheTtl, or until any business's mart pages
     * change; an address may search Config\Mart::$searchMaxPerIpPerMinute times a minute, then gets 429.
     * { query (the words looked for), businesses: [{slug, name, description, country_code, logo: {url, shape}|null,
     *   tags: [name], rating: {average, count}, age_restricted}], total, page, per_page, pages }; no businesses for a
     *   q with no words
     * @return ResponseInterface
     */
    public function search(): ResponseInterface
    {
        $q    = $this->request->getGet('q');
        $lang = $this->request->getGet('lang');
        $lang = is_string($lang) && array_key_exists($lang, listLanguages()) ? $lang : 'en-US';
        $page = filter_var($this->request->getGet('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $q    = is_string($q) ? $q : '';
        try {
            $words = BusinessSearchModel::wordsOf($q);
            if ($words === []) {
                return ApiResponse::success(model(BusinessSearchModel::class)->search($q, $lang, $page)); // nothing to look for: no query runs
            }
            if ($this->isSearchThrottled()) {
                return ApiResponse::error(lang('Mart.searchThrottled'), 429);
            }

            return ApiResponse::success(service('martCache')->rememberSearch([$words, $lang, $page],
                static fn (): array => model(BusinessSearchModel::class)->search($q, $lang, $page)));
        } catch (Throwable $e) {
            log_message('error', 'v1/mart/search: {message}', ['message' => $e->getMessage()]);

            return ApiResponse::error(lang('Mart.loadFailed'), 500);
        }
    }

    /**
     * GET /mart/webpage?business_slug=&lang=&page_slug=
     * A page the business designed itself (App\Controllers\Webpages), when it is published and among the oldest
     * PlanLimits::WEBPAGES of the business's plan (none on the free plan); page_slug left out or empty is its home
     * page. 404 when there is no such page to show: for the home page, the storefront shows the system home instead.
     * With preview={token} (Webpages::preview), the token's page is shown as saved, a draft too, and not cached; a
     * token that is not genuine, has expired or is another business's is a 404 with Mart.previewExpired.
     * { language, page: {public_id, slug, is_home, status (D or P), preview (shown by a token), name (null for the home page: the storefront's own word), meta:
     *   {title, description} (null for the home page: /mart/site's)}, menu: [{public_id, slug, is_home, name}] (the
     *   published pages), sections: [{public_id, section_type, design_code (the view sections/{design_code}),
     *   texts: {slot_code: text}, images: {slot_code: [url]}}] }
     * A text the page has none of in the language is the default language's.
     * @return ResponseInterface
     */
    public function webpage(): ResponseInterface
    {
        return $this->answer('v1/mart/webpage', function (int $businessId, string $lang): ResponseInterface {
            $slug = $this->request->getGet('page_slug');
            $slug = is_string($slug) && trim($slug) !== '' ? strtolower(trim($slug)) : WebpageMasterModel::HOME_SLUG;
            if (strlen($slug) > WebpageMasterModel::MAX_SLUG || preg_match(Webpages::SLUG_PATTERN, $slug) !== 1) {
                return ApiResponse::error(lang('Mart.pageNotFound'), 404);
            }
            $token     = $this->request->getGet('preview');
            $previewOf = $token === null || $token === '' ? null : WebpagePreview::pageOf($token, $businessId);
            if ($token !== null && $token !== '' && $previewOf === null) {
                return ApiResponse::error(lang('Mart.previewExpired'), 404);
            }
            $build = static function () use ($businessId, $lang, $slug, $previewOf): ?array {
                [$language, $rows] = model(MartCatalogModel::class)->languageOf($businessId, $lang);
                $plan              = model(SubscriptionMasterModel::class)->planOfBusiness($businessId)['plan_code'];
                $cap               = (int) config(PlanLimits::class)->limitOf($plan, PlanLimits::WEBPAGES);
                $page              = model(WebpageMasterModel::class)->publishedPage($businessId, $slug, $language, $rows[0]['language_code'] ?? $language, $cap, $previewOf);

                return $page === null ? null : ['language' => $language] + $page;
            };
            // a preview shows the page as saved this moment, for its one viewer: never cached
            $data = $previewOf !== null ? $build() : service('martCache')->remember($businessId, 'webpage', [$lang, $slug], $build);

            return $data === null ? ApiResponse::error(lang('Mart.pageNotFound'), 404) : ApiResponse::success($data);
        });
    }

    /**
     * GET /mart/design?business_slug=&lang=&design_code=
     * A design of Config\WebpageDesigns filled with its sample texts, for the Client app to show before the business
     * picks it, in the business's own colours and typefaces (those come from /mart/site): { language, section:
     * {public_id: null, section_type, design_code, texts: {slot_code: text}, images: {}}, image_slots: {slot_code:
     * {width, height, min, max}} }; the storefront draws a box of each image slot's size in place of the pictures.
     * @return ResponseInterface
     */
    public function design(): ResponseInterface
    {
        return $this->answer('v1/mart/design', function (int $businessId, string $lang): ResponseInterface {
            $designs = config(WebpageDesigns::class);
            $code    = $this->request->getGet('design_code');
            $design  = $designs->design($code);
            if ($design === null) {
                return ApiResponse::error(lang('Mart.designNotFound'), 404);
            }
            [$language] = model(MartCatalogModel::class)->languageOf($businessId, $lang);

            return ApiResponse::success([
                'language'    => $language,
                'section'     => [
                    'public_id'    => null,
                    'section_type' => $design['section_type'],
                    'design_code'  => $code,
                    'texts'        => $designs->sampleOf($design, $language),
                    'images'       => (object) [],
                ],
                'image_slots' => $design['images'],
            ]);
        });
    }

    /**
     * GET /mart/staff?business_slug=&lang=
     * { language, staff: [{public_id, name, avatar_url, bio, languages: [{code, proficiency}], attributes: [{name,
     *   values: [string]}], restrictions: {excluded_genders: [M|F|NB], age_min, age_max} or null, stores: [{public_id,
     *   name}]}] }
     * Only the people the business shows on its staff page (business_client_link.show_profile), by name; see
     * MartCatalogModel::staff(). An empty list is a business that shows no one.
     * @return ResponseInterface
     */
    public function staff(): ResponseInterface
    {
        return $this->answer('v1/mart/staff', function (int $businessId, string $lang): ResponseInterface {
            $data = service('martCache')->remember($businessId, 'staff', [$lang], function () use ($businessId, $lang): array {
                $catalog     = model(MartCatalogModel::class);
                [$language]  = $catalog->languageOf($businessId, $lang);

                return ['language' => $language, 'staff' => $catalog->staff($businessId, $language)];
            });

            return ApiResponse::success($data);
        });
    }

    /**
     * GET /mart/artifacts?business_slug=&lang=&ids=&category=&type=&sort=&page=&per_page=
     * - ids:      public_ids, comma-separated, at most Config\Mart::$maxPerPage; the cards come in that order, all on
     *             one page, and the other filters are not used
     * - category: public_id of an active category of the business (404 when it is not one)
     * - type:     P (products) or S (services)
     * - sort:     name (the default), price_asc, price_desc, rating, newest
     * - page, per_page: from 1, and up to Config\Mart::$maxPerPage
     * { language, artifacts: [{public_id, type, name, label, category: {public_id, name} or null, price: {active,
     *   compare, varies}, rating: {average, count}, cover_url}], total, page, per_page, pages }
     * price.varies: the active variants have more than one price, so price.active is the lowest ("from").
     * @return ResponseInterface
     */
    public function artifacts(): ResponseInterface
    {
        return $this->answer('v1/mart/artifacts', function (int $businessId, string $lang): ResponseInterface {
            $config = config(MartConfig::class);
            [$query, $errors] = $this->listQuery($config);
            if ($errors !== []) {
                return ApiResponse::error(lang('Mart.invalidQuery'), 422, $errors);
            }

            $data = service('martCache')->remember($businessId, 'artifacts', [$lang, $query], function () use ($businessId, $lang, $query): ?array {
                $catalog       = model(MartCatalogModel::class);
                [$language]    = $catalog->languageOf($businessId, $lang);
                if (isset($query['ids'])) {
                    $cards = $catalog->cardsByPublicIds($businessId, $language, $query['ids']);

                    return ['language' => $language, 'artifacts' => $cards, 'total' => count($cards), 'page' => 1, 'per_page' => count($query['ids']), 'pages' => 1];
                }
                if (isset($query['category'])) {
                    $categoryId = $catalog->categoryIdOf($businessId, $query['category']);
                    if ($categoryId === null) {
                        return null;
                    }
                    $query['category_id'] = $categoryId;
                }

                return ['language' => $language] + $catalog->cards($businessId, $language, $query);
            });

            return $data === null ? ApiResponse::error(lang('Mart.categoryNotFound'), 404) : ApiResponse::success($data);
        });
    }

    /**
     * GET /mart/artifact?business_slug=&lang=&public_id=
     * { language, artifact: {card, with rating.breakdown, description, tax: {calculation, percentage}},
     *   options: [{public_id, name, values: [{public_id, value, color_code}]}] (the attributes a variant is chosen by;
     *   color_code: #rrggbb or null),
     *   variants: [{public_id, sku, price: {active, compare}, attribute_values: [{attribute_public_id,
     *   value_public_id}], weight_grams, duration_minutes, booking_type, capacity, stock}],
     *   images: [{public_id, url, variant_public_id}] (the cover first), reviews: [{public_id, rating, title, message,
     *   reviewer_name, created_at, reply: {message, replied_at} or null}] (the newest approved ones) }
     * Only an active artifact, and only its active variants; 404 otherwise.
     * @return ResponseInterface
     */
    public function artifact(): ResponseInterface
    {
        return $this->answer('v1/mart/artifact', function (int $businessId, string $lang): ResponseInterface {
            $publicId = $this->request->getGet('public_id');
            if (! is_string($publicId) || ! preg_match(self::PUBLIC_ID_PATTERN, $publicId)) {
                return ApiResponse::error(lang('Mart.artifactNotFound'), 404);
            }

            $data = $this->artifactData($businessId, $lang, $publicId);

            return $data === null ? ApiResponse::error(lang('Mart.artifactNotFound'), 404) : ApiResponse::success($data);
        });
    }

    /**
     * GET /mart/slots?business_slug=&lang=&variant=&store=&date=&staff=
     * The times a customer may book an appointment (a variant with booking_type A) at one store, on one day; never
     * cached.
     * - variant: public_id of the variant (404 when it is not an active appointment variant of an active service)
     * - store:   public_id of one of the stores; the first of them by name when not given
     * - date:    Y-m-d, a business day of the store in its window: the booking rule (the variant's
     *            booking_horizon_days and notice, else the business's) counted in the store's timezone. When not
     *            given, the first day of the window with a free time (looking Config\Mart::$firstDateSearchDays days
     *            ahead), else the window's first day
     * - staff:   public_id of one of the store's people (auth_master's); anyone when not given
     * { language, service: {public_id, name, cover_url, variant: {public_id, label, duration_minutes, staff_required, people (the customers one booking is for: one name each at checkout),
     *   price: {active, compare}}}, rule: {horizon_days, notice_unit, notice_value, notice_time},
     *   store (the public_id answered for, null when no store can take a booking), window: {first_date, last_date} of
     *   that store or null, date (null with no window),
     *   stores: [{public_id, name, address: {line_1, line_2, city, subdivision_code, postal_code}, phone_number,
     *   timezone, first_date, last_date}],
     *   staff: [{public_id, name, restrictions: {excluded_genders: [M|F|NB], age_min, age_max} or null}] (the store's),
     *   slots: [{store_public_id, starts_at, ends_at, time, end_time, staff: [public_id]}] }
     * starts_at and ends_at are in ISO 8601 with the store's offset, time and end_time HH:MM on its clock. A slot's
     * staff are whom the booking would hold: when one person is needed, a start comes once for each person free then
     * (by start, then name); a person's restrictions are to be told to the customer before booking them.
     * @return ResponseInterface
     */
    public function slots(): ResponseInterface
    {
        return $this->answer('v1/mart/slots', function (int $businessId, string $lang): ResponseInterface {
            $publicId = $this->request->getGet('variant');
            $model    = model(MartSlotModel::class);
            $variant  = is_string($publicId) && preg_match(self::PUBLIC_ID_PATTERN, $publicId) ? $model->bookableVariant($businessId, $publicId) : null;
            $artifact = $variant === null ? null : $this->artifactData($businessId, $lang, $variant['artifact_public_id']);
            if ($artifact === null) {
                return ApiResponse::error(lang('Mart.variantNotBookable'), 404);
            }

            $get      = fn (string $name): string => is_string($value = $this->request->getGet($name)) ? trim($value) : '';
            $business = model(BusinessMasterModel::class)->find($businessId);
            $rule     = BookingWindow::effective($business, $variant);
            $now      = DateTimeImmutable::createFromInterface(Time::now('UTC'));
            $stores   = [];
            foreach ($model->storesFor($businessId, $variant['artifact_id'], $artifact['language']) as $store) {
                $dates = MartSlotModel::datesOf($rule, new DateTimeZone($store['timezone']), $now);
                if ($dates !== null) {
                    $stores[$store['public_id']] = $store + $dates;
                }
            }

            $errors = [];
            $store  = $stores === [] ? null : reset($stores);
            if (($storePublicId = $get('store')) !== '') {
                if (! isset($stores[$storePublicId])) {
                    $errors['store'] = lang('Mart.storeNotFound');
                } else {
                    $store = $stores[$storePublicId];
                }
            }
            $staff = [];
            foreach ($store['staff'] ?? [] as $clientId => $person) {
                $staff[$person['public_id']] = ['client_id' => $clientId] + $person;
            }
            $staffId = null;
            if (($staffPublicId = $get('staff')) !== '') {
                if (! isset($staff[$staffPublicId])) {
                    $errors['staff'] = lang('Mart.staffNotFound');
                } else {
                    $staffId = $staff[$staffPublicId]['client_id'];
                }
            }
            $window = $store === null ? null : ['first_date' => $store['first_date'], 'last_date' => $store['last_date']];
            $date   = $get('date');
            if ($date !== '' && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) {
                $errors['date'] = lang('Mart.invalidDate');
            } elseif ($date !== '' && $window !== null && ($date < $window['first_date'] || $date > $window['last_date'])) {
                $errors['date'] = lang('Mart.dateOutsideWindow', [$window['first_date'], $window['last_date']]);
            }
            if ($errors !== []) {
                return ApiResponse::error(lang('Mart.invalidQuery'), 422, $errors);
            }

            $slots = [];
            if ($store === null) {
                $date = null;
            } elseif ($date !== '') {
                $slots = $model->slotsOn($business, $variant, $store, $date, $staffId, $now);
            } else {
                // the first day with a free time, so the customer starts on one they can book
                $day  = new DateTimeImmutable($window['first_date']);
                $last = min(new DateTimeImmutable($window['last_date']), $day->modify('+' . (config(MartConfig::class)->firstDateSearchDays - 1) . ' days'));
                $date = $window['first_date'];
                for (; $day <= $last; $day = $day->modify('+1 day')) {
                    $slots = $model->slotsOn($business, $variant, $store, $day->format('Y-m-d'), $staffId, $now);
                    if ($slots !== []) {
                        $date = $day->format('Y-m-d');
                        break;
                    }
                }
            }

            return ApiResponse::success([
                'language' => $artifact['language'],
                'service'  => self::service($artifact, $variant['public_id'], ['duration_minutes' => $variant['duration_minutes'], 'staff_required' => $variant['staff_required'],
                    'people' => $variant['people']]),
                'rule'   => ['horizon_days' => $rule['booking_horizon_days'], 'notice_unit' => $rule['booking_notice_unit'],
                    'notice_value' => $rule['booking_notice_value'], 'notice_time' => $rule['booking_notice_time'] === null ? null : substr($rule['booking_notice_time'], 0, 5)],
                'store'  => $store['public_id'] ?? null,
                'window' => $window,
                'date'   => $date,
                'stores' => array_values(array_map(static fn (array $s): array => ['public_id' => $s['public_id'], 'name' => $s['name'], 'address' => $s['address'],
                    'phone_number' => $s['phone_number'], 'timezone' => $s['timezone'], 'first_date' => $s['first_date'], 'last_date' => $s['last_date']], $stores)),
                'staff'  => array_values(array_map(static fn (array $p): array => ['public_id' => $p['public_id'], 'name' => $p['name'],
                    'restrictions' => $p['restrictions']], $staff)),
                'slots'  => $slots,
            ]);
        });
    }

    /**
     * GET /mart/sessions?business_slug=&lang=&variant=&store=&staff=&date_from=&date_to=
     * The sessions of a group service (a variant with booking_type G) a customer may book now: open, at a physical
     * store, with a scheduled slot, a seat left, and their booking not closed (booking_closes_at, else their start, is
     * after now); never cached. A customer books a whole session, every slot of it.
     * - variant:   public_id of the variant (404 when it is not an active group variant of an active service)
     * - store:     public_id of one of the stores; every store when not given
     * - staff:     public_id of one of the people the sessions (at the store, when given) hold; anyone when not given
     * - date_from, date_to: Y-m-d, either or both; the sessions starting on those days, on the store's clock (a
     *              session lasting days is found by its first)
     * { language, service: {public_id, name, cover_url, variant: {public_id, label, duration_minutes, capacity,
     *   price: {active, compare}}},
     *   stores: [{public_id, name, address: {line_1, line_2, city, subdivision_code, postal_code}, phone_number,
     *   timezone}] (those with a session to book, by name; the name and address in the answer's language where it has
     *   them),
     *   staff: [{public_id, name, restrictions: {excluded_genders: [M|F|NB], age_min, age_max} or null}] (whom the
     *   sessions of the store, or of every store, hold; by name),
     *   sessions: [{public_id, name, description, store_public_id, starts_at, ends_at, booking_closes_at, capacity,
     *   seats_booked, seats_available, staff: [public_id], slots: [{slot_number, starts_at, ends_at, staff: [public_id]}]}] }
     * The datetimes are in ISO 8601 with the store's offset; sessions by start, slots by start. The filters leave out
     * sessions, never stores or people, so the lists can still be chosen from.
     * @return ResponseInterface
     */
    public function sessions(): ResponseInterface
    {
        return $this->answer('v1/mart/sessions', function (int $businessId, string $lang): ResponseInterface {
            $publicId = $this->request->getGet('variant');
            $model    = model(MartSessionModel::class);
            $variant  = is_string($publicId) && preg_match(self::PUBLIC_ID_PATTERN, $publicId) ? $model->groupVariant($businessId, $publicId) : null;
            $artifact = $variant === null ? null : $this->artifactData($businessId, $lang, $variant['artifact_public_id']);
            if ($artifact === null) {
                return ApiResponse::error(lang('Mart.variantNotGroup'), 404);
            }

            $get   = fn (string $name): string => is_string($value = $this->request->getGet($name)) ? trim($value) : '';
            $now   = DateTimeImmutable::createFromInterface(Time::now('UTC'));
            $found = $model->bookable($businessId, $variant['id'], $artifact['language'], $now);

            $errors  = [];
            $storeId = null;
            if (($storePublicId = $get('store')) !== '') {
                $storeId = self::idOf($found['stores'], $storePublicId);
                if ($storeId === null) {
                    $errors['store'] = lang('Mart.storeNotFound');
                }
            }
            // the people of the store's sessions, or of every store's
            $inStore = $storeId === null ? $found['sessions'] : array_filter($found['sessions'], static fn (array $s): bool => $s['store_id'] === $storeId);
            $held    = array_unique(array_merge([], ...array_column($inStore, 'staff')));
            $staff   = array_filter($found['staff'], static fn (int $clientId): bool => in_array($clientId, $held, true), ARRAY_FILTER_USE_KEY);
            $staffId = null;
            if (($staffPublicId = $get('staff')) !== '') {
                $staffId = self::idOf($staff, $staffPublicId);
                if ($staffId === null) {
                    $errors['staff'] = lang('Mart.staffNotFound');
                }
            }
            $dates = [];
            foreach (['date_from', 'date_to'] as $name) {
                $date = $get($name);
                if ($date === '') {
                    continue;
                }
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
                    $errors[$name] = lang('Mart.invalidDate');
                } else {
                    $dates[$name] = $date;
                }
            }
            if (isset($dates['date_from'], $dates['date_to']) && $dates['date_to'] < $dates['date_from']) {
                $errors['date_to'] = lang('Mart.dateToBeforeFrom');
            }
            if ($errors !== []) {
                return ApiResponse::error(lang('Mart.invalidQuery'), 422, $errors);
            }

            $sessions = array_filter($inStore, static fn (array $s): bool => ($staffId === null || in_array($staffId, $s['staff'], true))
                && (! isset($dates['date_from']) || $s['local_start_date'] >= $dates['date_from'])
                && (! isset($dates['date_to']) || $s['local_start_date'] <= $dates['date_to']));
            $ref = static fn (array $clientIds): array => array_values(array_map(static fn (int $id): string => $found['staff'][$id]['public_id'], $clientIds));

            return ApiResponse::success([
                'language' => $artifact['language'],
                'service'  => self::service($artifact, $variant['public_id'], ['duration_minutes' => $variant['duration_minutes'], 'capacity' => $variant['capacity']]),
                'stores'   => array_values($found['stores']),
                'staff'    => array_values($staff),
                'sessions' => array_values(array_map(static fn (array $s): array => [
                    'public_id'         => $s['public_id'],
                    'name'              => $s['name'],
                    'description'       => $s['description'],
                    'store_public_id'   => $found['stores'][$s['store_id']]['public_id'],
                    'starts_at'         => $s['starts_at'],
                    'ends_at'           => $s['ends_at'],
                    'booking_closes_at' => $s['booking_closes_at'],
                    'capacity'          => $s['capacity'],
                    'seats_booked'      => $s['seats_booked'],
                    'seats_available'   => $s['seats_available'],
                    'staff'             => $ref($s['staff']),
                    'slots'             => array_map(static fn (array $slot): array => array_merge($slot, ['staff' => $ref($slot['staff'])]), $s['slots']),
                ], $sessions)),
            ]);
        });
    }

    /**
     * POST /mart/quote, JSON { business_slug, lang, lines: [cart line], shipping, pickup_store, discount, payment,
     * subdivision_code }
     * What the cart costs now and what may be chosen for it: MartOrderModel::quote(). subdivision_code, optional, is the
     * province delivered to: a home delivery limited to other provinces comes unavailable (area). A line that cannot be had as the
     * cart has it any more comes with its problem, {code: not_found | out_of_stock | only_left | slot_taken |
     * session_gone | seats_left, available}; the mart checks the whole cart with this as the checkout starts.
     * 422 when the request is not well formed, errors by field.
     * @return ResponseInterface
     */
    public function quote(): ResponseInterface
    {
        return $this->answerJson('v1/mart/quote', function (array $business, string $language, array $input): ResponseInterface {
            if ($business['is_business_open'] !== BusinessMasterModel::OPEN) {
                return self::closed();
            }
            [$cart, $choice, $errors] = $this->checkoutInput($input);
            if ($errors !== []) {
                return ApiResponse::error(lang('Mart.invalidCheckout'), 422, $errors);
            }

            return ApiResponse::success(model(MartOrderModel::class)->quote($business, $language, $cart, $choice, self::now()));
        });
    }

    /**
     * POST /mart/order, JSON: /mart/quote's, with each appointment and session line's participants (one name per
     * seat), and customer: {first_name, last_name, email, telephone}, delivery: {line_1, line_2, city,
     * subdivision_code, postal_code} for a home delivery, pickup_point for a locker or pickup point.
     * 201 { order: {key, ...GET /mart/order's} }: key is what shows the order, given only here; order_number is the
     * business's number of it, what the customer is shown (App\Libraries\OrderNumber).
     * 409 when it cannot be placed as it is: errors by field (lines.<key>, shipping, discount, payment, address.<field>,
     * pickup_point, lines.<key>.participants) and data: {reason, quote}. 422 when the request is not well formed.
     * 429 when this IP address or email address placed too many orders lately (Config\MartOrderLimit).
     * @return ResponseInterface
     */
    public function placeOrder(): ResponseInterface
    {
        return $this->answerJson('v1/mart/order', function (array $business, string $language, array $input): ResponseInterface {
            if ($business['is_business_open'] !== BusinessMasterModel::OPEN) {
                return self::closed();
            }
            [$cart, $choice, $errors] = $this->checkoutInput($input, true);
            [$customer, $delivery, $more] = $this->customerInput($input);
            $errors += $more;
            if ($cart === [] && ! isset($errors['lines'])) {
                $errors['lines'] = 'required';
            }
            if ($errors !== []) {
                return ApiResponse::error(lang('Mart.invalidCheckout'), 422, $errors);
            }

            // across all businesses, so one script can neither empty a shop's stock nor fill its calendar
            $guard = service('martOrderGuard');
            $ip    = $this->request->getIPAddress();
            if ($guard->isBlocked($customer['email'], $ip)) {
                return ApiResponse::error(lang('Mart.tooManyOrders'), 429);
            }

            $orders = model(MartOrderModel::class);
            try {
                $placed = $orders->place($business, $language, $cart, $choice, $customer, $delivery, self::now());
            } catch (OrderRefusedException $e) {
                return service('response')->setStatusCode(409)->setJSON(['status' => 'error', 'message' => lang('Mart.orderRefused'),
                    'errors' => $e->errors, 'data' => ['reason' => $e->reason, 'quote' => $e->quote]]);
            }
            $guard->record($customer['email'], $ip);
            service('martCache')->forget((int) $business['id']);
            OrderMailer::placed($placed['id'], $placed['key']);

            return ApiResponse::success(['order' => ['key' => $placed['key']] + $orders->order((int) $business['id'], $placed['order_number'], $placed['key'], $language)], 201);
        });
    }

    /**
     * POST /mart/order/report-payment, multipart (or JSON without a slip): business_slug, number (or public_id), key,
     * reference, slip (JPEG, PNG, WebP or PDF, at most Config\Mart::$maxSlipFileSize)
     * The customer, with the order's key, says they paid it: a reference, a slip, or both. The people of its store are
     * told to check it; it stays unpaid until they mark it received. 200 { order: GET /mart/order's }, its
     * payment.reported_at set; 404 for a wrong key; 409 when nothing is due; 422 for neither, or a bad file.
     * @return ResponseInterface
     */
    public function reportPayment(): ResponseInterface
    {
        $endpoint = 'v1/mart/order/report-payment';
        $input    = $this->request->getPost();
        if ($input === [] || $input === null) {
            try {
                $input = $this->request->getJSON(true);
            } catch (Throwable) {
                $input = null;
            }
        }
        if (! is_array($input)) {
            return ApiResponse::error(lang('Mart.invalidCheckout'), 400);
        }
        $text      = static fn (string $name): string => is_string($input[$name] ?? null) ? trim($input[$name]) : '';
        $config    = config(MartConfig::class);
        $reference = $text('reference');
        $file      = $this->request->getFile('slip');
        $hasFile   = $file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE;
        $errors    = [];
        if (mb_strlen($reference) > 100) {
            $errors['reference'] = 'too_long';
        }
        $extension = null;
        if ($hasFile) {
            if (! service('imageProcessor')->isGenuineUpload($file) || $file->getSize() > $config->maxSlipFileSize) {
                $errors['slip'] = 'invalid';
            } else {
                $extension = self::SLIP_TYPES[$file->getMimeType()] ?? null;
                if ($extension === null) {
                    $errors['slip'] = 'type';
                }
            }
        }
        if ($reference === '' && ! $hasFile) {
            $errors['reference'] = 'required';
        }
        if ($errors !== []) {
            return ApiResponse::error(lang('Mart.paymentReportInvalid'), 422, $errors);
        }

        try {
            $businessId = service('martCache')->businessIdOf($text('business_slug'));
            $order      = $businessId === null ? null
                : model(MartOrderModel::class)->findWithKey($businessId, $text('number') !== '' ? $text('number') : $text('public_id'), $text('key'));
            if ($order === null) {
                return ApiResponse::error(lang('Mart.orderNotFound'), 404);
            }
            $folder = rtrim($config->orderSlipUploadPath, '/') . '/';
            if ($hasFile && ! is_dir($folder) && ! @mkdir($folder, 0750, true) && ! is_dir($folder)) {
                throw new RuntimeException('Cannot create ' . $folder);
            }
            $source = $hasFile ? $file->getTempName() : null;
            $saved  = null;
            $save   = $hasFile ? static function (int $paymentId) use ($source, $folder, $extension, &$saved): string {
                $name = $paymentId . '-' . bin2hex(random_bytes(8)) . '.' . $extension;
                if (! @copy($source, $folder . $name)) {
                    throw new RuntimeException('Cannot save ' . $folder . $name);
                }
                $saved = $folder . $name;

                return $name;
            } : null;
            try {
                model(SalesOrderModel::class)->reportPayment($order, $reference === '' ? null : $reference, $save, self::now());
            } catch (DomainException) {
                return ApiResponse::error(lang('Mart.nothingDue'), 409);
            } catch (Throwable $e) {
                if ($saved !== null) {
                    @unlink($saved); // the transaction rolled back: no row points at it
                }
                throw $e;
            }
            [$language] = model(MartCatalogModel::class)->languageOf($businessId, $text('lang'));

            return ApiResponse::success(['order' => model(MartOrderModel::class)->order($businessId, $order['order_number'], $text('key'), $language)], 200,
                lang('Mart.paymentReported'));
        } catch (Throwable $e) {
            log_message('error', $endpoint . ': {message}', ['message' => $e->getMessage()]);

            return ApiResponse::error(lang('Mart.loadFailed'), 500);
        }
    }

    /**
     * GET /mart/order?business_slug=&lang=&number=&key= (or public_id= in place of number)
     * An order, by the business's order number, for whoever has its key: MartOrderModel::order(). 404 for a wrong
     * key, as for no order.
     * @return ResponseInterface
     */
    public function order(): ResponseInterface
    {
        return $this->answer('v1/mart/order', function (int $businessId, string $lang): ResponseInterface {
            $reference = $this->request->getGet('number') ?? $this->request->getGet('public_id');
            $key       = $this->request->getGet('key');
            $language  = model(MartCatalogModel::class)->languageOf($businessId, $lang)[0];
            $order     = is_string($reference) && is_string($key) ? model(MartOrderModel::class)->order($businessId, $reference, $key, $language) : null;

            return $order === null ? ApiResponse::error(lang('Mart.orderNotFound'), 404) : ApiResponse::success(['order' => $order]);
        });
    }

    /**
     * POST /mart/order/lookup, JSON: business_slug, lang, number (the business's order number, IN2611-0001), contact
     * (the email address or the telephone number the order was placed with)
     * A customer who comes back to the business's mart finds their order without its key: only that business's
     * orders, and only when both match. 200 { order: GET /mart/order's } (never its key); 404 when either does not
     * match, alike, so neither can be told apart; 422 for a missing number or contact; 429 after
     * Config\Mart::$lookupMaxFailures wrong tries at the order number within $lookupWindow.
     * @return ResponseInterface
     */
    public function lookupOrder(): ResponseInterface
    {
        return $this->answerJson('v1/mart/order/lookup', function (array $business, string $language, array $input): ResponseInterface {
            $number  = is_string($input['number'] ?? null) ? strtoupper(trim($input['number'])) : '';
            $contact = is_string($input['contact'] ?? null) ? trim($input['contact']) : '';
            $errors  = [];
            if ($number === '' || strlen($number) > 24) {
                $errors['number'] = $number === '' ? 'required' : 'invalid';
            }
            if ($contact === '' || mb_strlen($contact) > 64) {
                $errors['contact'] = $contact === '' ? 'required' : 'invalid';
            }
            if ($errors !== []) {
                return ApiResponse::error(lang('Mart.lookupInvalid'), 422, $errors);
            }

            $config   = config(MartConfig::class);
            $cache    = service('cache');
            $cacheKey = 'mart_lookup_fail_' . hash('sha256', $business['id'] . '|' . $number);
            $failures = $cache->get($cacheKey);
            $failures = is_array($failures) && $failures['until'] > time() ? $failures : ['count' => 0, 'until' => time() + $config->lookupWindow];
            if ($failures['count'] >= $config->lookupMaxFailures) {
                return ApiResponse::error(lang('Mart.lookupBlocked'), 429);
            }

            $order = model(MartOrderModel::class)->orderByContact((int) $business['id'], $number, $contact, $language);
            if ($order === null) {
                $failures['count']++;
                $cache->save($cacheKey, $failures, max(1, $failures['until'] - time()));

                return ApiResponse::error(lang('Mart.lookupNotFound'), 404);
            }
            $cache->delete($cacheKey);

            return ApiResponse::success(['order' => $order]);
        });
    }

    /**
     * POST /mart/order-history/request, JSON: business_slug, lang, email
     * A link into the order history of the email address at the business is emailed to it, when the business has an
     * order placed with it. The answer is the same either way, so no one learns who has ordered where, and the email
     * goes out after the answer (AfterResponse), so its time tells nothing either. 200 always; 422 for an address that
     * is not one; 429 after Config\Mart::$historyMaxPerBusiness asks for the address at the business, or
     * $historyMaxPerEmail at all of them, within $historyWindow.
     * @return ResponseInterface
     */
    public function requestHistory(): ResponseInterface
    {
        return $this->answerJson('v1/mart/order-history/request', function (array $business, string $language, array $input): ResponseInterface {
            $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
            if ($email === '' || strlen($email) > 64 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return ApiResponse::error(lang('Mart.historyInvalidEmail'), 422, ['email' => $email === '' ? 'required' : 'invalid']);
            }
            $config     = config(MartConfig::class);
            $businessId = (int) $business['id'];
            $counters   = [
                ['mart_history_' . hash('sha256', $businessId . '|' . $email), $config->historyMaxPerBusiness],
                ['mart_history_' . hash('sha256', $email), $config->historyMaxPerEmail],
            ];
            $cache = service('cache');
            $now   = time();
            foreach ($counters as [$key, $max]) {
                $entry = $cache->get($key);
                if (is_array($entry) && $entry['until'] > $now && $entry['count'] >= $max) {
                    return ApiResponse::error(lang('Mart.historyBlocked'), 429);
                }
            }
            // every ask counts, whether a link goes out or not
            foreach ($counters as [$key]) {
                $entry = $cache->get($key);
                $entry = is_array($entry) && $entry['until'] > $now ? $entry : ['count' => 0, 'until' => $now + $config->historyWindow];
                $entry['count']++;
                $cache->save($key, $entry, max(1, $entry['until'] - $now));
            }

            $response = ApiResponse::success(null, 200, lang('Mart.historyRequested'));
            if (! model(MartOrderModel::class)->hasOrdersOf($businessId, $email)) {
                return $response;
            }
            $token = model(OrderHistoryAccessModel::class)->createLink($businessId, $email, $now + $config->historyLinkMinutes * MINUTE, $now);
            $lang  = $input['lang'] ?? null;

            return AfterResponse::defer($response, static function () use ($business, $businessId, $email, $token, $config, $lang): void {
                service('emailService')->send(EmailService::TYPE_ORDER_HISTORY_LINK, $email, [
                    'business_name' => $business['business_name'],
                    'email'         => $email,
                    'minutes'       => $config->historyLinkMinutes,
                    'link'          => MartAddress::shop(is_string($lang) ? $lang : null, $business['business_slug'],
                        'my-order-history/open?token=' . rawurlencode($token)),
                ], is_string($lang) ? $lang : null, [], $businessId);
            });
        });
    }

    /**
     * POST /mart/order-history/open, JSON: business_slug, token (the emailed link's)
     * 200 { session, expires_at (UTC ISO 8601) }: the session the mart keeps for the customer, never shown in an
     * address; 404 for a link that is wrong, used, expired or of another business, alike.
     * @return ResponseInterface
     */
    public function openHistory(): ResponseInterface
    {
        return $this->answerJson('v1/mart/order-history/open', function (array $business, string $language, array $input): ResponseInterface {
            $config    = config(MartConfig::class);
            $now       = time();
            $expiresAt = $now + $config->historySessionHours * HOUR;
            $session   = model(OrderHistoryAccessModel::class)->openLink((int) $business['id'], is_string($input['token'] ?? null) ? $input['token'] : '', $expiresAt, $now);

            return $session === null ? ApiResponse::error(lang('Mart.historyLinkInvalid'), 404)
                : ApiResponse::success(['session' => $session, 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $expiresAt)]);
        });
    }

    /**
     * POST /mart/order-history, JSON: business_slug, session
     * 200 { email, orders: MartOrderModel::history() (created_at on the business's clock) }; 401 for a session that is wrong, over or of another business.
     * @return ResponseInterface
     */
    public function history(): ResponseInterface
    {
        return $this->answerJson('v1/mart/order-history', function (array $business, string $language, array $input): ResponseInterface {
            $email = model(OrderHistoryAccessModel::class)->emailOf((int) $business['id'], is_string($input['session'] ?? null) ? $input['session'] : '', time());
            if ($email === null) {
                return ApiResponse::error(lang('Mart.historySessionEnded'), 401);
            }

            return ApiResponse::success(['email' => $email, 'orders' => model(MartOrderModel::class)->history($business, $email)]);
        });
    }

    /**
     * POST /mart/order-history/close, JSON: business_slug, session. The customer signs out. 200 always.
     * @return ResponseInterface
     */
    public function closeHistory(): ResponseInterface
    {
        return $this->answerJson('v1/mart/order-history/close', function (array $business, string $language, array $input): ResponseInterface {
            model(OrderHistoryAccessModel::class)->endSession((int) $business['id'], is_string($input['session'] ?? null) ? $input['session'] : '');

            return ApiResponse::success(null);
        });
    }

    /** Now, which a test can set (Time::setTestNow()) */
    private static function now(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface(Time::now('UTC'));
    }

    /**
     * answer() for a POST with a JSON body: the business_slug and lang come in it
     * @param callable(array, string, array): ResponseInterface $answer given business_master, the language answered
     *                                                                   in, and the body
     */
    /** Counts this search against the address's allowance for the minute; true once it is used up */
    private function isSearchThrottled(): bool
    {
        $cache = service('cache');
        $key   = 'mart_search_ip_' . intdiv(time(), MINUTE) . '_' . hash('sha256', $this->request->getIPAddress());
        $count = (int) ($cache->get($key) ?? 0) + 1;
        $cache->save($key, $count, 2 * MINUTE);

        return $count > config(MartConfig::class)->searchMaxPerIpPerMinute;
    }

    private function answerJson(string $endpoint, callable $answer): ResponseInterface
    {
        try {
            $input = $this->request->getJSON(true);
        } catch (Throwable) {
            $input = null;
        }
        if (! is_array($input)) {
            return ApiResponse::error(lang('Mart.invalidCheckout'), 400);
        }
        $slug = $input['business_slug'] ?? null;
        if (! is_string($slug) || trim($slug) === '') {
            return ApiResponse::error(lang('Mart.slugRequired'), 400);
        }
        $lang = $input['lang'] ?? '';
        $lang = is_string($lang) && array_key_exists($lang, listLanguages()) ? $lang : '';

        try {
            $businessId = service('martCache')->businessIdOf(trim($slug));
            if ($businessId === null) {
                return ApiResponse::error(lang('Mart.businessNotFound'), 404);
            }
            $business   = model(BusinessMasterModel::class)->find($businessId);
            [$language] = model(MartCatalogModel::class)->languageOf($businessId, $lang);

            return $answer($business, $language, $input);
        } catch (Throwable $e) {
            log_message('error', $endpoint . ': {message}', ['message' => $e->getMessage()]);

            return ApiResponse::error(lang('Mart.loadFailed'), 500);
        }
    }

    /**
     * The key of the row with the public_id
     * @param array<int, array{public_id: string}> $rows id => row
     * @return int|null
     */
    private static function idOf(array $rows, string $publicId): ?int
    {
        return array_key_first(array_filter($rows, static fn (array $row): bool => $row['public_id'] === $publicId));
    }

    /**
     * The service and the variant being booked, as /mart/slots and /mart/sessions send them
     * @param array  $artifact        artifactData()
     * @param string $variantPublicId
     * @param array  $extra           More of the variant
     * @return array { public_id, name, cover_url, variant: {public_id, label, ...$extra, price: {active, compare} or null} }
     */
    private static function service(array $artifact, string $variantPublicId, array $extra): array
    {
        $card   = $artifact['artifact'];
        $values = [];
        foreach ($artifact['options'] as $option) {
            foreach ($option['values'] as $value) {
                $values[$value['public_id']] = $value['value'];
            }
        }
        $row = current(array_filter($artifact['variants'], static fn (array $v): bool => $v['public_id'] === $variantPublicId)) ?: null;

        return [
            'public_id' => $card['public_id'],
            'name'      => $card['name'],
            'cover_url' => $card['cover_url'],
            'variant'   => [
                'public_id' => $variantPublicId,
                'label'     => implode(' / ', array_filter(array_map(static fn (array $v): ?string => $values[$v['value_public_id']] ?? null, $row['attribute_values'] ?? []))),
            ] + $extra + ['price' => $row['price'] ?? null],
        ];
    }

    /**
     * /mart/artifact's answer, from the cache when it can
     * @return array|null null when there is no such active artifact
     */
    private function artifactData(int $businessId, string $lang, string $publicId): ?array
    {
        return service('martCache')->remember($businessId, 'artifact', [$lang, $publicId], function () use ($businessId, $lang, $publicId): ?array {
            $catalog    = model(MartCatalogModel::class);
            [$language] = $catalog->languageOf($businessId, $lang);
            $artifact   = $catalog->artifact($businessId, $language, $publicId);

            return $artifact === null ? null : ['language' => $language] + $artifact;
        });
    }

    /**
     * Finds the business and the asked language, then answers with $answer; a failure is logged and answered 500
     * @param string                                     $endpoint for the error log
     * @param callable(int, string): ResponseInterface   $answer   given the business id and the asked lang ('' for none)
     * @return ResponseInterface
     */
    private function answer(string $endpoint, callable $answer): ResponseInterface
    {
        $slug = $this->request->getGet('business_slug');
        if (! is_string($slug) || trim($slug) === '') {
            return ApiResponse::error(lang('Mart.slugRequired'), 400);
        }
        $lang = $this->request->getGet('lang');
        $lang = is_string($lang) && array_key_exists($lang, listLanguages()) ? $lang : '';

        try {
            $businessId = service('martCache')->businessIdOf(trim($slug));
            if ($businessId === null) {
                return ApiResponse::error(lang('Mart.businessNotFound'), 404);
            }

            return $answer($businessId, $lang);
        } catch (Throwable $e) {
            log_message('error', $endpoint . ': {message}', ['message' => $e->getMessage()]);

            return ApiResponse::error(lang('Mart.loadFailed'), 500);
        }
    }

    /**
     * The checked filters of /mart/artifacts, in a fixed shape so equal queries share a cache key
     * @param MartConfig $config
     * @return array{0: array, 1: array<string, string>} [query, errors by parameter]
     */
    private function listQuery(MartConfig $config): array
    {
        $get    = fn (string $name): string => is_string($value = $this->request->getGet($name)) ? trim($value) : '';
        $errors = [];

        $ids = $get('ids');
        if ($ids !== '') {
            $list = array_values(array_unique(array_filter(array_map('trim', explode(',', $ids)), static fn (string $id): bool => $id !== '')));
            if (count($list) > $config->maxPerPage) {
                $errors['ids'] = lang('Mart.tooManyIds', [$config->maxPerPage]);
            } elseif ($list === [] || array_filter($list, static fn (string $id): bool => ! preg_match(self::PUBLIC_ID_PATTERN, $id)) !== []) {
                $errors['ids'] = lang('Mart.invalidIds');
            }

            return [['ids' => $list], $errors];
        }

        $query = ['sort' => $get('sort') === '' ? 'name' : $get('sort')];
        if (! array_key_exists($query['sort'], MartCatalogModel::SORTS)) {
            $errors['sort'] = lang('Mart.invalidSort');
        }
        $type = $get('type');
        if ($type !== '') {
            if (! in_array($type, [ArtifactMasterModel::TYPE_PRODUCT, ArtifactMasterModel::TYPE_SERVICE], true)) {
                $errors['type'] = lang('Mart.invalidType');
            }
            $query['type'] = $type;
        }
        $category = $get('category');
        if ($category !== '') {
            if (! preg_match(self::PUBLIC_ID_PATTERN, $category)) {
                $errors['category'] = lang('Mart.categoryNotFound');
            }
            $query['category'] = $category;
        }
        foreach (['page' => [1, PHP_INT_MAX, 1], 'per_page' => [1, $config->maxPerPage, $config->defaultPerPage]] as $name => [$min, $max, $default]) {
            $value = $get($name);
            if ($value === '') {
                $query[$name] = $default;
            } elseif (ctype_digit($value) && strlen($value) <= 9 && (int) $value >= $min && (int) $value <= $max) {
                $query[$name] = (int) $value;
            } else {
                $errors[$name] = $name === 'page' ? lang('Mart.invalidPage') : lang('Mart.invalidPerPage', [$max]);
            }
        }
        ksort($query);

        return [$query, $errors];
    }
    /**
     * 409 for a quote or an order of a business that is not open on the mart (business_master.is_business_open N):
     * data.reason "closed"
     * @return ResponseInterface
     */
    private static function closed(): ResponseInterface
    {
        return service('response')->setStatusCode(409)->setJSON(['status' => 'error', 'message' => lang('Mart.shopClosed'),
            'errors' => ['business' => 'closed'], 'data' => ['reason' => 'closed']]);
    }
}
