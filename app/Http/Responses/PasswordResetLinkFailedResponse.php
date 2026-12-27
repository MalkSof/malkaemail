<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse as Contract;
use Laravel\Fortify\Http\Responses\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers the same as a successful request when the account does not exist or
 * was throttled, so the form cannot be used to find out who has an account.
 */
class PasswordResetLinkFailedResponse implements Contract
{
    public function __construct(private string $status) {}

    public function toResponse($request): Response
    {
        $hidden = in_array($this->status, [Password::INVALID_USER, Password::RESET_THROTTLED], true);

        return $hidden
            ? (new SuccessfulPasswordResetLinkRequestResponse(Password::RESET_LINK_SENT))->toResponse($request)
            : (new FailedPasswordResetLinkRequestResponse($this->status))->toResponse($request);
    }
}
