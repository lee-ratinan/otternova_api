<?php

namespace App\Filters;

use App\Libraries\ApiResponse;
use App\Models\AuthAccountModel;
use App\Models\AuthTokenDenylistModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;
use UnexpectedValueException;

/**
 * Lets a request through only with a valid "Authorization: Bearer <jwt>": signature, exp and nbf check out,
 * the jti has not been signed out, the account still exists and is active, and the token was issued after the
 * account's last password change (except the one session that changed its own password).
 * With arguments, it also limits the account type: 'jwt:S' lets only staff through, 'jwt:C' only clients.
 * The controller reads the account from service('authContext').
 */
class JwtAuth implements FilterInterface
{
    /**
     * @param RequestInterface $request
     * @param array|null       $arguments Account types allowed (S, C); any type when empty
     * @return ResponseInterface|null
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! preg_match('/^Bearer\s+(\S+)$/i', $request->getHeaderLine('Authorization'), $matches)) {
            return ApiResponse::error(lang('Auth.signInRequired'), 401);
        }

        try {
            $claims = service('jwt')->decode($matches[1]);
        } catch (UnexpectedValueException|DomainException) {
            return ApiResponse::error(lang('Auth.sessionExpired'), 401);
        }

        // a valid token of the wrong type: a client calling a staff endpoint or the other way round
        if (! empty($arguments) && ! in_array($claims->typ, $arguments, true)) {
            return ApiResponse::error(lang('Auth.wrongAccountType'), 403);
        }

        if (model(AuthTokenDenylistModel::class)->isRevoked((string) $claims->jti)) {
            return ApiResponse::error(lang('Auth.sessionExpired'), 401);
        }

        $account = model(AuthAccountModel::class)->findForSessionByUid((string) $claims->sub, (string) $claims->typ);
        if ($account === null) {
            return ApiResponse::error(lang('Auth.sessionExpired'), 401);
        }
        if ($account['account_status'] !== AuthAccountModel::STATUS_ACTIVE) {
            return ApiResponse::error(lang('Auth.accountNotActive'), 403);
        }

        // a password reset or change signs out every session from before it: a stolen token stops working with it
        $changedAt = $account['password_changed_at'] ?? null;
        if ($changedAt !== null && (int) ($claims->iat ?? 0) < (int) $changedAt && (string) $claims->jti !== $account['password_changed_jti']) {
            return ApiResponse::error(lang('Auth.sessionExpired'), 401);
        }
        unset($account['password_changed_at'], $account['password_changed_jti']);

        service('authContext')->set($claims, $account);

        return null;
    }

    /**
     * @param RequestInterface  $request
     * @param ResponseInterface $response
     * @param array|null        $arguments
     * @return void
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
