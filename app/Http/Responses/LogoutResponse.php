<?php

namespace App\Http\Responses;

use Filament\Auth\Http\Responses\LogoutResponse as FilamentLogoutResponse;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * The merchant dashboard has no sign-in page, so signing out there returns to the website.
 */
class LogoutResponse extends FilamentLogoutResponse
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        return Filament::getCurrentPanel()?->getId() === 'merchant'
            ? redirect()->away(config('app.frontend_url'))
            : parent::toResponse($request);
    }
}
