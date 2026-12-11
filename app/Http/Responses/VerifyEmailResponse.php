<?php

namespace App\Http\Responses;

use Laravel\Fortify\Http\Responses\VerifyEmailResponse as FortifyResponse;

class VerifyEmailResponse extends FortifyResponse
{
    public function toResponse($request)
    {
        if (! $request->wantsJson() && $request->user()->onboarding_step === 0) {
            $request->session()->forget('url.intended');

            return to_route('getting-started');
        }

        return parent::toResponse($request);
    }
}
