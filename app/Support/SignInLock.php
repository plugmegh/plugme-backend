<?php

namespace App\Support;

use Closure;
use Illuminate\Cache\RateLimiter;

/**
 * Stops password guessing by locking an email and internet address pair.
 *
 * Emails without an account lock in the same way, so a lock reveals nothing.
 */
class SignInLock
{
    public function __construct(private RateLimiter $limiter) {}

    /**
     * Runs one sign-in try, or refuses with status 429 while the pair is locked.
     *
     * The try is counted before the password is checked, so requests sent at the
     * same time get no extra guesses. The last allowed failure restarts the clock,
     * which makes every lock last its full time.
     *
     * @param  Closure(): bool  $signIn
     */
    public function attempt(string $email, string $ip, Closure $signIn): bool
    {
        $maxAttempts = config('auth.lockout.max_attempts');
        $minutes = config('auth.lockout.minutes');
        $key = 'sign-in:'.hash('sha256', $email.'|'.$ip);

        $attempts = $this->limiter->increment($key, $minutes * 60);

        abort_if($attempts > $maxAttempts, 429, "Too many tries. Wait {$minutes} minutes or reset your password.");

        if ($signIn()) {
            $this->limiter->clear($key);

            return true;
        }

        if ($attempts === $maxAttempts) {
            $this->limiter->clear($key);
            $this->limiter->increment($key, $minutes * 60, $maxAttempts);
        }

        return false;
    }
}
