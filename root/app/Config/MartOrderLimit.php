<?php

namespace Config;

/**
 * How many orders the public checkout (POST /v1/mart/order) takes; see App\Libraries\MartOrderGuard. Only the counts
 * below apply: the checkout has no form token, honeypot or spam check.
 */
class MartOrderLimit extends ContactForm
{
    /** Orders placed per IP address (to all businesses together) / per customer email address within $throttleWindow seconds */
    public int $maxPerIp       = 10;
    public int $maxPerEmail    = 5;
    public int $throttleWindow = HOUR;
}
