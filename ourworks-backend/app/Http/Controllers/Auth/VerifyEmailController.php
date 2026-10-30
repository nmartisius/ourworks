<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Foundation\Auth\EmailVerificationRequest;

class VerifyEmailController extends Controller
{
    /**
     * Mark the signed-in user's email as verified. The request checks that the
     * signed link was issued for this user and their current email.
     */
    public function __invoke(EmailVerificationRequest $request): UserResource
    {
        $request->fulfill();

        return UserResource::make($request->user()->load('pseudonyms'));
    }
}
