<?php

namespace App\Providers;

use App\Http\Responses\LogoutResponse;
use App\Models\User;
use App\Rules\NotCommonPassword;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LogoutResponseContract::class, LogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The website signs in with cookies only, so bearer tokens are ignored.
        Sanctum::getAccessTokenFromRequestUsing(fn () => null);

        Password::defaults(fn () => Password::min(8)->max(72)->rules([new NotCommonPassword]));

        // Stored in the activity log, so renaming a class never breaks old entries.
        Relation::morphMap(['user' => User::class]);

        $this->configureRateLimits();
    }

    /**
     * Limits requests by internet address and by email. Phone networks put many
     * people behind one address, so the email limits are the strict ones.
     */
    private function configureRateLimits(): void
    {
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            $this->emailsPerHour(is_string($request->email) ? $request->email : ''),
        ]);

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perHour(100)
                ->by('failures:'.$request->ip())
                ->after(fn (Response $response) => $response->getStatusCode() === 422),
        ]);

        RateLimiter::for('send-verification', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            $this->emailsPerHour($request->user()->email),
        ]);

        RateLimiter::for('verify-email', fn (Request $request) => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinute(10)->by('email:'.$request->route('hash')),
        ]);
    }

    /**
     * Counts only accepted requests, so a refused password does not use up a try.
     */
    private function emailsPerHour(string $email): Limit
    {
        return Limit::perHour(3)
            ->by('email:'.Str::lower($email))
            ->after(fn (Response $response) => $response->isSuccessful());
    }
}
