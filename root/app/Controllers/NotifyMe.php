<?php

namespace App\Controllers;

use App\Libraries\ApiResponse;
use App\Libraries\ContactFormGuard;
use App\Models\NotifyMeModel;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\App;
use Config\NotifyMe as NotifyMeConfig;
use Throwable;

/**
 * The website's public notify-me form: no sign-in needed. Registrations go to the notify_me table.
 * Its bot and flood checks are described in App\Libraries\NotifyMeGuard.
 */
class NotifyMe extends BaseController
{
    use ContactInputTrait;

    /**
     * GET /notify-me-token
     * A single-use token for one submission of the form, sent back as form_token
     * @return ResponseInterface
     */
    public function formToken(): ResponseInterface
    {
        return ApiResponse::success([
            'form_token' => service('notifyMeGuard')->issueToken(),
            'expires_in' => config(NotifyMeConfig::class)->tokenMaxAge,
        ]);
    }

    /**
     * POST /notify-me { email, purpose, locale, form_token, website? }
     * Registers an email address to be told about the purpose. website is the honeypot: the form hides it.
     * A honeypot hit, or an address already registered, gets the same 201 as a new one, so no one can find out
     * from here who is registered.
     * @return ResponseInterface
     */
    public function submit(): ResponseInterface
    {
        $config = config(NotifyMeConfig::class);
        $guard  = service('notifyMeGuard');
        $input  = $this->jsonInput();

        $honeypot = $input[$config->honeypotField] ?? '';
        if (! is_string($honeypot) || trim($honeypot) !== '') {
            return $this->received();
        }

        $token = $input['form_token'] ?? null;
        if ($guard->checkToken($token) !== ContactFormGuard::TOKEN_OK) {
            return ApiResponse::error(lang('NotifyMe.formExpired'), 400);
        }

        $email   = mb_strtolower($this->cleanText($input['email'] ?? null, true), 'UTF-8');
        $purpose = $input['purpose'] ?? null;
        $locale  = $input['locale'] ?? null;
        $errors  = [];
        if (strlen($email) > $config->emailMaxLength || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = lang('NotifyMe.emailInvalid');
        }
        if (! in_array($purpose, $config->purposes, true)) {
            $errors['purpose'] = lang('NotifyMe.purposeInvalid');
        }
        if (! in_array($locale, config(App::class)->supportedLocales, true)) {
            $errors['locale'] = lang('NotifyMe.localeInvalid');
        }
        if ($errors !== []) {
            return ApiResponse::error(lang('NotifyMe.invalid'), 422, $errors);
        }

        $ip = $this->request->getIPAddress();
        if ($guard->isBlocked($email, $ip)) {
            return ApiResponse::error(lang('NotifyMe.tooMany'), 429);
        }
        $guard->record($email, $ip);

        try {
            model(NotifyMeModel::class)->register(['email_address' => $email, 'purpose' => $purpose, 'locale' => $locale]);
        } catch (Throwable $e) {
            log_message('error', 'Notify-me registration could not be saved: {message}', ['message' => $e->getMessage()]);

            return ApiResponse::error(lang('NotifyMe.saveFailed'), 500);
        }
        $guard->consumeToken($token);

        return $this->received();
    }

    /**
     * @return ResponseInterface
     */
    private function received(): ResponseInterface
    {
        return ApiResponse::success(null, 201, lang('NotifyMe.received'));
    }

    /**
     * @return array The JSON body as an array; [] when it is missing or not JSON
     */
    private function jsonInput(): array
    {
        try {
            $input = $this->request->getJSON(true);
        } catch (HTTPException) {
            return [];
        }

        return is_array($input) ? $input : [];
    }
}
