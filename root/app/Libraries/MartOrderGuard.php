<?php

namespace App\Libraries;

/**
 * Keeps floods out of the public checkout (POST /v1/mart/order), with the counts of ContactFormGuard per IP address
 * and per email address and the limits of Config\MartOrderLimit. An order takes stock or a time slot until it is paid
 * and sends an email, so without these one script could empty a shop or fill its calendar.
 * The counts are across all businesses, and their cache keys are their own: they never mix with the contact form's.
 */
class MartOrderGuard extends ContactFormGuard
{
    protected function tokenPurpose(): string
    {
        return 'mart-order-token';
    }

    protected function keyPrefix(): string
    {
        return 'mart_order';
    }
}
