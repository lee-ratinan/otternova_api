<?php

namespace App\Libraries;

/**
 * Keeps bots and floods out of the public notify-me form, in the layers of ContactFormGuard that apply to it (form
 * token, honeypot, counts per IP address and email address), with the counts of Config\NotifyMe.
 * Its tokens and counts are its own: neither mixes with the contact form's.
 */
class NotifyMeGuard extends ContactFormGuard
{
    protected function tokenPurpose(): string
    {
        return 'notify-me-token';
    }

    protected function keyPrefix(): string
    {
        return 'notify_me';
    }
}
