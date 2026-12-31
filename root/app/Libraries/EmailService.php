<?php

namespace App\Libraries;

use App\Models\EmailLogModel;
use InvalidArgumentException;
use Throwable;

/**
 * Sends every kind of email the API sends. Each kind is a TYPE_* constant whose subject and body
 * come from the Email language file (Email.<type>.subject / Email.<type>.body). The body goes out as
 * HTML inside Views/email/template-v1.php (whose other text is Email.template.*), with the plain
 * text as the alternative part. A placeholder given as a table (see send()) is a table in the HTML.
 * Where the HTML is laid out differently, its text is Email.<type>.html instead of the body: [[code]]...[[/code]] is a
 * code to copy and [[panel]]...[[/panel]] a box whose first line stands out. A link that is a paragraph of its own is a
 * button labelled Email.<type>.button. The colours are inline for light mode; the c-* classes give the dark ones, in the
 * template's <style>.
 * An email to a business's customer (send()'s $businessId) carries that business's name and logo instead of OtterNova's.
 * Every email that deliver() handles is written to email_log (App\Models\EmailLogModel), sent or not.
 */
class EmailService
{
    public const TYPE_LOGIN_OTP          = 'login_otp';
    public const TYPE_ACCOUNT_ACTIVATION = 'account_activation';
    public const TYPE_ACCOUNT_EXISTS     = 'account_exists';
    public const TYPE_PASSWORD_RESET     = 'password_reset';
    public const TYPE_BUSINESS_INVITATION = 'business_invitation';
    public const TYPE_BUSINESS_INVITATION_EXISTING = 'business_invitation_existing'; // to a client account: accept to join
    public const TYPE_ORDER_CANCELLED      = 'order_cancelled';      // to the customer: an unpaid order was cancelled
    public const TYPE_ORDER_CANCELLED_PAID = 'order_cancelled_paid'; // to the customer: a paid order was cancelled, a refund to come
    public const TYPE_ORDER_RESCHEDULED    = 'order_rescheduled';    // to the customer: a booking moved to another time
    public const TYPE_ORDER_PLACED         = 'order_placed';         // to the customer: the order, and how to pay it
    public const TYPE_ORDER_PLACED_PAID    = 'order_placed_paid';    // to the customer: the order, paid already
    public const TYPE_ORDER_HISTORY_LINK   = 'order_history_link';   // to the customer: the link into their order history at a business

    /** In beta, only these domains (lowercase, without "@") get real emails */
    private const BETA_ALLOWED_DOMAINS     = ['otternova.com'];

    /** In beta, these known testers (lowercase) also get real emails */
    private const BETA_ALLOWED_EMAILS = [
        'lee.ratinan@gmail.com',
        'tattananan.boss@gmail.com',
    ];

    /** In beta, emails to these domains (lowercase, without "@") go to the tester's own address instead */
    private const BETA_REDIRECT_DOMAINS = [
        'eikin.otternova.com' => 'lee.ratinan@gmail.com',
        'tat.otternova.com'   => 'tattananan.boss@gmail.com',
        'fauzi.otternova.com' => 'hamamul.fauzi@gmail.com',
        'jate.otternova.com'  => 'lee.ratinan@gmail.com'
    ];

    private const TEMPLATE = 'email/template-v1';

    private const FONT = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI','Leelawadee UI',Thonburi,'Noto Sans Thai',Arial,sans-serif;";

    /** Type of the email being sent, for email_log */
    private ?string $type = null;

    /** Locale of the email being sent, for the template text (null: the request's locale) */
    private ?string $locale = null;

    /** The tables of the email being sent, by placeholder (see send()) */
    private array $tables = [];

    /** The text of the email being sent for the HTML, with each table's placeholder as its token (null: the body) */
    private ?string $htmlBody = null;

    /** The label of the button in the email being sent (null: its link stays a link) */
    private ?string $button = null;

    /** The business the email being sent is from, as brandOf() gives it (null: OtterNova) */
    private ?array $brand = null;

    /**
     * @param string $type One of the TYPE_* constants
     * @param string $to
     * @param array       $data   Placeholders for the subject and body
     * @param string|null $locale The recipient's language, such as their preferred_language; null for the request's
     *                            locale. See supportedLocale() for how it maps onto Config\App::$supportedLocales. A
     *                            line not translated into it yet falls back to Config\App::$defaultLocale
     * @param array       $tables Placeholders of $data that the HTML shows as a table instead of their plain text, each a
     *                            list of rows: ['item' => string, 'detail' => ?string, 'quantity' => int|string|null,
     *                            'amount' => string, 'total' => true for the total]. The placeholder should be a paragraph of its own in the body
     * @param int|null    $businessId The business_master.id whose customer the email is to; null for OtterNova's own emails
     * @return bool
     */
    public function send(string $type, string $to, array $data = [], ?string $locale = null, array $tables = [], ?int $businessId = null): bool
    {
        if (! in_array($type, [self::TYPE_LOGIN_OTP, self::TYPE_ACCOUNT_ACTIVATION, self::TYPE_ACCOUNT_EXISTS, self::TYPE_PASSWORD_RESET, self::TYPE_BUSINESS_INVITATION,
            self::TYPE_BUSINESS_INVITATION_EXISTING,
            self::TYPE_ORDER_CANCELLED, self::TYPE_ORDER_CANCELLED_PAID, self::TYPE_ORDER_RESCHEDULED,
            self::TYPE_ORDER_PLACED, self::TYPE_ORDER_PLACED_PAID, self::TYPE_ORDER_HISTORY_LINK], true)) {
            throw new InvalidArgumentException('Unknown email type: ' . $type);
        }

        $this->type   = $type;
        $this->locale = $this->supportedLocale($locale);
        $this->tables = $tables;
        try {
            $this->brand    = $businessId === null ? null : $this->brandOf($businessId);
            $tokens         = [];
            foreach (array_keys($tables) as $name) {
                $tokens[$name] = self::tableToken($name);
            }
            $this->htmlBody = $this->optionalLine($type . '.html', array_merge($data, $tokens))
                ?? $this->line($type . '.body', array_merge($data, $tokens));
            $this->button   = $this->optionalLine($type . '.button');

            return $this->deliver($to, $this->line($type . '.subject', $data), $this->line($type . '.body', $data));
        } finally {
            $this->type     = null;
            $this->locale   = null;
            $this->tables   = [];
            $this->htmlBody = null;
            $this->button   = null;
            $this->brand    = null;
        }
    }

    /**
     * The full HTML email: the plain-text body as HTML paragraphs (links made clickable) inside the template,
     * with the template's own text translated.
     * @param string      $subject
     * @param string      $body   Plain text; blank lines separate paragraphs
     * @param string|null $locale As in send()
     * @param array       $tables As in send(): a paragraph that is only a table's token (see tableToken()) becomes that table
     * @param string|null $button The label of the button that a paragraph that is only a link becomes; null leaves it a link
     * @param array|null  $brand  As brandOf() gives it; null for OtterNova
     * @return string
     */
    public function render(string $subject, string $body, ?string $locale = null, array $tables = [], ?string $button = null, ?array $brand = null): string
    {
        $previous     = $this->locale;
        $this->locale = $this->supportedLocale($locale);
        try {
            $address = $this->line('template.company_address');

            $closing = $brand === null ? $this->line('template.closing_message') : $this->line('template.business_closing', ['business_name' => $brand['name']]);
            if ($brand !== null && str_contains($body, $closing)) {
                $closing = ''; // the body says it already
            }

            return strtr(view(self::TEMPLATE, ['brand' => $brand], ['saveData' => false]), [
                '{{lang}}'                 => esc($this->locale ?? service('request')->getLocale()),
                '{{subject}}'              => esc($subject),
                '{{font}}'                 => self::FONT,
                '{{preheader}}'            => esc($this->preheader($body)),
                '{{email_content}}'        => $this->bodyToHtml($body, $tables, $button),
                '{{closing_message}}'      => $closing === '' ? '' : esc($closing) . '<br><br>',
                '{{best_regards}}'         => esc($this->line('template.best_regards')),
                '{{team_name}}'            => esc($brand['name'] ?? $this->line('template.team_name')),
                '{{sent_by}}'              => $brand === null ? '' : esc($this->line('template.sent_by', ['business_name' => $brand['name']])),
                '{{company_name}}'         => esc($this->line('template.company_name')),
                '{{company_address_line}}' => $address === '' ? '' : nl2br(esc($address), false) . '<br>',
                '{{contact_support}}'      => esc($this->line('template.contact_support')),
                '{{privacy_policy}}'       => esc($this->line('template.privacy_policy')),
                '{{all_rights_reserved}}'  => esc($this->line('template.all_rights_reserved')),
                '{{year}}'                 => date('Y'),
            ]);
        } finally {
            $this->locale = $previous;
        }
    }

    /**
     * The name and logo an email to a business's customer carries
     * @param int $businessId business_master.id
     * @return array{name: string, logo_path: string|null, logo_shape: string|null}|null Null when there is no such business
     */
    protected function brandOf(int $businessId): ?array
    {
        return db_connect()->table('business_master b')->select('b.business_name AS name, w.logo_path, w.logo_shape')
            ->join('business_website w', 'w.business_id = b.id', 'left')->where('b.id', $businessId)->get()->getRowArray();
    }

    /**
     * A BCP 47 tag as one of Config\App::$supportedLocales: the same tag (any case), else the first one of the same
     * language (th-TH -> th, en-GB -> en-US); null when it is empty or no supported locale has its language
     * @param string|null $tag
     * @return string|null
     */
    public function supportedLocale(?string $tag): ?string
    {
        $tag = strtolower(str_replace('_', '-', trim((string) $tag)));
        if ($tag === '') {
            return null;
        }
        $supported = config('App')->supportedLocales;
        foreach ($supported as $locale) {
            if (strtolower($locale) === $tag) {
                return $locale;
            }
        }
        $language = explode('-', $tag, 2)[0];
        foreach ($supported as $locale) {
            if (strtolower(explode('-', $locale, 2)[0]) === $language) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * Email.<key> in $this->locale, or in the default locale while it has no translation there yet
     * (the framework itself would fall back to "en", which has no files, and return the key)
     * @param string $key
     * @param array  $data
     * @return string
     */
    private function line(string $key, array $data = []): string
    {
        $line = lang('Email.' . $key, $data, $this->locale);
        if ($line === 'Email.' . $key) {
            $line = lang('Email.' . $key, $data, config('App')->defaultLocale);
        }

        return $line;
    }

    /**
     * line(), or null when neither locale has it
     * @param string $key
     * @param array  $data
     * @return string|null
     */
    private function optionalLine(string $key, array $data = []): ?string
    {
        $line = $this->line($key, $data);

        return $line === 'Email.' . $key ? null : $line;
    }

    /**
     * What stands for a table in the body that render() is given
     * @param string $name The table's placeholder
     * @return string
     */
    public static function tableToken(string $name): string
    {
        return '[[table:' . $name . ']]';
    }

    /**
     * What the inbox shows after the subject: the text after the greeting, without links and layout marks
     * @param string $body
     * @return string
     */
    private function preheader(string $body): string
    {
        $text = preg_replace('/^.*?\R{2,}/s', '', trim($body), 1);
        $text = preg_replace(['~https?://\S+~', '~\[\[[^\]]*\]\]~', '/\s+/'], ' ', $text);

        return mb_strimwidth(trim(preg_replace('/ {2,}/', ' ', $text)), 0, 140, '…');
    }

    /**
     * Plain text to HTML: escaped, blank lines start a new paragraph, single line breaks become <br>, and http(s) links
     * become clickable; a paragraph that is only a table's token is that table, one that is only a link is the button,
     * and [[code]] and [[panel]] are as the class says. The last paragraph after a code or button is a quieter note.
     * @param string      $body
     * @param array       $tables As in send()
     * @param string|null $button As in render()
     * @return string
     */
    private function bodyToHtml(string $body, array $tables = [], ?string $button = null): string
    {
        // a panel is one block, blank lines and all: a business's payment instruction may have them
        $blocks = preg_split('/(\[\[panel\]\].*?\[\[\/panel\]\])|\R{2,}/s', trim($body), -1, PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $blocks = array_values(array_filter(array_map('trim', $blocks), static fn (string $block): bool => $block !== ''));
        $html   = '';
        $acted  = false;
        foreach ($blocks as $i => $block) {
            foreach ($tables as $name => $rows) {
                if ($block === self::tableToken((string) $name)) {
                    $html .= $this->tableToHtml($rows);

                    continue 2;
                }
            }
            if (preg_match('/^\[\[code\]\](.*)\[\[\/code\]\]$/s', $block, $match)) {
                $html .= $this->codeToHtml(trim($match[1]));
                $acted = true;
            } elseif (preg_match('/^\[\[panel\]\](.*)\[\[\/panel\]\]$/s', $block, $match)) {
                $html .= $this->panelToHtml(trim($match[1]));
            } elseif ($button !== null && preg_match('~^https?://[^\s<]+$~', $block)) {
                $html .= $this->buttonToHtml($button, $block);
                $acted = true;
            } elseif ($acted && $i === count($blocks) - 1) {
                $html .= '<p class="c-mute" style="margin:0 0 24px;' . self::FONT . 'font-size:14px;line-height:1.65;color:#5a6761;">' . $this->textToHtml($block) . "</p>\n";
            } else {
                $html .= '<p class="c-text" style="margin:0 0 18px;' . self::FONT . 'font-size:16px;line-height:1.65;color:#33403b;">' . $this->textToHtml($block) . "</p>\n";
            }
        }

        return $html;
    }

    /** Text escaped, with its line breaks, and its http(s) links clickable */
    private function textToHtml(string $text): string
    {
        return preg_replace('~https?://[^\s<]+~', '<a class="c-link" href="$0" style="color:#a4531a;word-break:break-all;">$0</a>', nl2br(esc($text), false));
    }

    /** A code to copy, large in a box of its own */
    private function codeToHtml(string $code): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px;"><tr>'
            . '<td class="c-panel c-head m-code" align="center" bgcolor="#f1f4f2" style="background-color:#f1f4f2;border-radius:10px;padding:22px 12px;'
            . "font-family:Menlo,Consolas,'Courier New',monospace;font-size:38px;line-height:1.2;font-weight:700;letter-spacing:9px;color:#14201c;\">"
            . esc($code) . "</td></tr></table>\n";
    }

    /** A box whose first line stands out */
    private function panelToHtml(string $text): string
    {
        [$first, $rest] = array_pad(preg_split('/\R/', $text, 2), 2, '');

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;"><tr>'
            . '<td class="c-panel c-text" bgcolor="#f1f4f2" style="background-color:#f1f4f2;border-radius:10px;padding:16px 18px;' . self::FONT . 'font-size:15px;line-height:1.6;color:#33403b;">'
            . '<strong class="c-head" style="color:#14201c;">' . $this->textToHtml($first) . '</strong>'
            . ($rest === '' ? '' : '<br>' . $this->textToHtml($rest)) . "</td></tr></table>\n";
    }

    /** A link as a button, with the link itself below it for when the button does not work */
    private function buttonToHtml(string $label, string $url): string
    {
        return '<table role="presentation" class="m-btn" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 20px;"><tr>'
            . '<td class="c-btn" align="center" bgcolor="#a4531a" style="background-color:#a4531a;border-radius:8px;">'
            . '<a class="c-btnt" href="' . esc($url) . '" style="display:inline-block;padding:14px 28px;' . self::FONT . 'font-size:16px;line-height:1.3;font-weight:700;color:#ffffff;text-decoration:none;">'
            . esc($label) . "</a></td></tr></table>\n"
            . '<p class="c-mute" style="margin:0 0 24px;' . self::FONT . 'font-size:13px;line-height:1.6;color:#5a6761;">'
            . esc($this->line('template.button_fallback')) . '<br>' . $this->textToHtml($url) . "</p>\n";
    }

    /**
     * Rows as a table the width of the content: the item (its detail below it), the quantity and the amount
     * @param array $rows As in send()
     * @return string
     */
    private function tableToHtml(array $rows): string
    {
        $cell  = self::FONT . 'font-size:15px;line-height:1.5;color:#33403b;border-bottom:1px solid #dfe5e2;padding:12px 0;vertical-align:top;';
        $total = self::FONT . 'font-size:17px;line-height:1.5;font-weight:700;color:#14201c;padding:14px 0 0;vertical-align:top;';
        $html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:0 0 22px;">' . "\n";
        foreach ($rows as $row) {
            $item   = esc((string) ($row['item'] ?? ''));
            $amount = esc((string) ($row['amount'] ?? ''));
            if (! empty($row['total'])) {
                $html .= '<tr><td class="c-head" style="' . $total . '">' . $item . '</td>'
                    . '<td class="c-head" colspan="2" align="right" style="' . $total . 'padding-left:12px;white-space:nowrap;">' . $amount . "</td></tr>\n";

                continue;
            }
            $detail = trim((string) ($row['detail'] ?? ''));
            if ($detail !== '') {
                $item .= '<br><span class="c-mute" style="font-size:13px;color:#5a6761;">' . esc($detail) . '</span>';
            }
            $quantity = (string) ($row['quantity'] ?? '');
            $html    .= '<tr>'
                . '<td class="c-line c-text" style="' . $cell . 'word-break:break-word;">' . $item . '</td>'
                . '<td class="c-line c-text" align="right" style="' . $cell . 'padding-left:12px;white-space:nowrap;">' . ($quantity === '' ? '' : '× ' . esc($quantity)) . '</td>'
                . '<td class="c-line c-text" align="right" style="' . $cell . 'padding-left:12px;white-space:nowrap;">' . $amount . '</td>'
                . "</tr>\n";
        }

        return $html . "</table>\n";
    }

    /**
     * Sends the email for real in production, and in beta only to known testers (see recipientFor()).
     * Everywhere else, and for anyone else in beta, the log line stands in for the email.
     * @param string $to
     * @param string $subject
     * @param string $body
     * @return bool
     */
    protected function deliver(string $to, string $subject, string $body): bool
    {
        $recipient = $this->recipientFor($to);
        if ($recipient === null) {
            log_message('info', "Email to {to}: {subject}\n{body}", ['to' => $to, 'subject' => $subject, 'body' => $body]);
            $this->logEmail($to, null, $subject, EmailLogModel::STATUS_SUPPRESSED);

            return true;
        }
        $intended = $to;
        if ($recipient !== $to) {
            log_message('info', 'Email to {to} redirected to {recipient}', ['to' => $to, 'recipient' => $recipient]);
            $to = $recipient;
        }

        $email = service('email');
        $email->setFrom((string) (env('NO_REPLY_EMAIL') ?: 'no-reply@otternova.com'), $this->brand['name'] ?? 'OtterNova');
        $email->setTo($to);
        $email->setSubject($subject);
        $email->setMailType('html');
        $email->setMessage($this->render($subject, $this->htmlBody ?? $body, $this->locale, $this->tables, $this->button, $this->brand));
        $email->setAltMessage($body);

        if (! $email->send(false)) {
            log_message('error', 'Email to {to} failed: {subject}', ['to' => $to, 'subject' => $subject]);
            $this->logEmail($intended, $to, $subject, EmailLogModel::STATUS_FAILED, $email->printDebugger([]));
            $email->clear();

            return false;
        }
        $email->clear();
        log_message('info', 'Email sent to {to}: {subject}', ['to' => $to, 'subject' => $subject]);
        $this->logEmail($intended, $to, $subject, EmailLogModel::STATUS_SENT);

        return true;
    }

    /**
     * Writes the email to email_log. A log that cannot be written never stops the email: it is reported instead.
     * @param string      $recipient   The address it was for
     * @param string|null $deliveredTo Where it really went (null: nowhere)
     * @param string      $subject
     * @param string      $status      EmailLogModel::STATUS_*
     * @param string|null $error       Why it failed
     */
    protected function logEmail(string $recipient, ?string $deliveredTo, string $subject, string $status, ?string $error = null): void
    {
        try {
            model(EmailLogModel::class)->record($this->type ?? 'unknown', $recipient, $deliveredTo, $this->locale, $subject, $status, $error);
        } catch (Throwable $e) {
            log_message('error', 'email_log not written for {to}: {message}', ['to' => $recipient, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Where an email to this address really goes, or null when it does not go out: the address itself in production;
     * in beta, the address itself for BETA_ALLOWED_EMAILS and BETA_ALLOWED_DOMAINS, or the tester's address for
     * BETA_REDIRECT_DOMAINS; nowhere in any other environment.
     * @param string $to
     * @return string|null
     */
    protected function recipientFor(string $to): ?string
    {
        if (ENVIRONMENT === 'production') {
            return $to;
        }
        if (ENVIRONMENT !== 'beta') {
            return null;
        }

        $address = strtolower(trim($to));
        if (in_array($address, self::BETA_ALLOWED_EMAILS, true)) {
            return $to;
        }
        $at = strrpos($address, '@');
        if ($at === false) {
            return null;
        }
        $domain = substr($address, $at + 1);
        if (isset(self::BETA_REDIRECT_DOMAINS[$domain])) {
            return self::BETA_REDIRECT_DOMAINS[$domain];
        }

        return in_array($domain, self::BETA_ALLOWED_DOMAINS, true) ? $to : null;
    }
}
