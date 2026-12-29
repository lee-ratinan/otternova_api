<?php

namespace App\Libraries;

/**
 * The addresses of otternova_mart, {LINK_MART}{locale}/{business_slug}/{path}: which words a business_slug may not be,
 * and the links to a shop's pages in the emails
 */
final class MartAddress
{
    /**
     * The mart's own pages and the pages and actions of a shop: the fixed words of otternova_mart's
     * app/Config/Routes.php, to be kept with it, and the spellings close enough to be taken for them
     */
    private const PAGES = [
        // the mart's own
        'search', 'terms-of-service', 'privacy-policy',
        // a shop's
        'home', 'pages', 'design-preview', 'product', 'service', 'search-sessions', 'search-slots', 'cart', 'checkout', 'check-out',
        'payment', 'check-order-status', 'my-order-history', 'contact-us', 'policies', 'report', 'staff',
        // what a shop's forms are sent to
        'add-to-cart', 'remove-from-cart', 'update-cart', 'clear-cart', 'checkout-init', 'checkout-confirm', 'checkout-quote',
        'retrieve-order-status', 'retrieve-order-history',
    ];

    private function __construct()
    {
    }

    /** Whether $slug is a page of the mart or one of Config\App::$supportedLocales (in any case), so no business's */
    public static function isReserved(string $slug): bool
    {
        $slug = strtolower($slug);

        return in_array($slug, self::PAGES, true) || in_array($slug, array_map('strtolower', config('App')->supportedLocales), true);
    }

    /**
     * A link to a page of a shop, in the language the email with it is sent in (EmailService::send()'s $locale)
     * @param string|null $language The customer's; null, or one that is not supported, for the request's
     * @param string      $path     Encoded, with its query, e.g. check-order-status/A-1
     */
    public static function shop(?string $language, string $businessSlug, string $path): string
    {
        $locale = service('emailService')->supportedLocale($language) ?? service('request')->getLocale();

        return rtrim((string) env('LINK_MART', ''), '/') . '/' . $locale . '/' . rawurlencode($businessSlug) . '/' . $path;
    }
}
