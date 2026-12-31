<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EmailVerificationController extends Controller
{
    /**
     * Confirms the email address from the emailed link and returns to the website.
     *
     * The signature is checked before the database is read. Expired, changed and
     * outdated links all lead to the page that explains how to get a new one.
     */
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = $request->hasValidSignature() ? User::find($id) : null;

        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->backToWebsite('expired');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return $this->backToWebsite('ok');
    }

    public function send(Request $request): Response
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->noContent();
    }

    private function backToWebsite(string $status): RedirectResponse
    {
        return redirect()->away(config('app.frontend_url')."/email-confirmed?status={$status}");
    }
}
