<?php

namespace Config;

/**
 * Settings for the public notify-me form (GET /v1/notify-me-token, POST /v1/notify-me); see App\Libraries\NotifyMeGuard.
 * The oldest token age, honeypot field and email length are the contact form's (Config\ContactForm).
 */
class NotifyMe extends ContactForm
{
    /**
     * What visitors can ask to be notified of (notify_me.purpose, at most 50 characters); anything else is refused.
     * Add one here to use the form for something new.
     * @var list<string>
     */
    public array $purposes = ['2027-launch'];

    /** Shorter than the contact form's: there is one field, which a browser can fill in by itself */
    public int $tokenMinAge = 1;

    /** Registrations accepted per IP address / per email address within $throttleWindow seconds */
    public int $maxPerIp    = 10;
    public int $maxPerEmail = 5;
}
