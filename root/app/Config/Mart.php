<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * The public endpoints of a business's pages on the marketplace (otternova_mart): App\Controllers\Mart,
 * App\Models\MartCatalogModel and App\Libraries\MartCache
 */
class Mart extends BaseConfig
{
    /**
     * Seconds an answer stays in the cache. A change made in the Client app clears the business's answers at once
     * (App\Filters\MartCacheRefresh), so this only bounds what that cannot see, such as a change made straight in
     * the database.
     */
    public int $cacheTtl = 600;

    /** Seconds a business_slug => business id lookup stays in the cache */
    public int $slugTtl = 600;

    /** Seconds a page of the marketplace search (/mart/search) is cached; any change to a business's mart pages clears it sooner */
    public int $searchCacheTtl = 120;

    /** The most searches (/mart/search) an address may make in a minute; more get 429 */
    public int $searchMaxPerIpPerMinute = 30;

    /** Artifacts a page of /mart/artifacts has when the request does not say */
    public int $defaultPerPage = 12;

    /** The most a page of /mart/artifacts may have, and the most public_ids it may ask for at once */
    public int $maxPerPage = 48;

    /** Artifacts of the site's "highest rated", by artifact_master.rating_average */
    public int $highestRatedCount = 3;

    /** Approved reviews /mart/artifact sends, the newest first */
    public int $reviewCount = 10;

    /**
     * Minutes between the starts /mart/slots offers, on the store's clock (30: 10:00, 10:30 ...); an opening at 10:15
     * offers 10:30 first
     */
    public int $slotStepMinutes = 30;

    /** Days /mart/slots looks through for the first with a free time, when no date is asked for */
    public int $firstDateSearchDays = 14;

    /** The transfer slips customers send with /mart/order/report-payment, kept at {$orderSlipUploadPath}{order_payment.slip_path}; never under public/ */
    public string $orderSlipUploadPath = WRITEPATH . 'uploads/order-slips/';

    /** Largest slip accepted, in bytes */
    public int $maxSlipFileSize = 10 * 1024 * 1024;

    /** Lines a cart may send to /mart/quote and /mart/order, as many as the mart's cart may hold */
    public int $maxCartLines = 50;

    /**
     * Wrong email addresses or telephone numbers allowed per order number within $lookupWindow seconds on
     * /mart/order/lookup, so the contact of a known order number cannot be guessed
     */
    public int $lookupMaxFailures = 5;
    public int $lookupWindow      = 15 * MINUTE;

    /** How long the emailed link into a customer's order history works, once, and the session it opens lasts */
    public int $historyLinkMinutes  = 30;
    public int $historySessionHours = 24;

    /**
     * History links asked for an email address within $historyWindow seconds: at one business, and at all of them,
     * so the form cannot flood an inbox
     */
    public int $historyMaxPerBusiness = 3;
    public int $historyMaxPerEmail    = 10;
    public int $historyWindow         = HOUR;

    /**
     * A mart order paid ahead with one of these method_code values (Config\BusinessPayment::$methods) is cancelled when
     * it is still unpaid this many seconds after it was placed and no payment was reported, so its stock, slots and
     * seats come free again (php spark orders:expire-unpaid). Cash and "other" are paid at the shop, so never expire.
     */
    public int $unpaidOrderExpiry = DAY;
    /** @var list<string> */
    public array $expiringPaymentMethods = ['bank_transfer', 'promptpay'];
}
