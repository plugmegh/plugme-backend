<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * Sends requests the way a browser on the website does: with an origin, and
 * with nothing but the session cookie carried from one request to the next.
 */
trait UsesWebsiteSession
{
    private const WEBSITE = 'https://web.test';

    private const PASSWORD = 'quiet-river-lamp-42';

    protected function setUpUsesWebsiteSession(): void
    {
        config([
            'app.frontend_url' => self::WEBSITE,
            'sanctum.stateful' => ['web.test'],
            'session.driver' => 'database',
            'auth.timebox_duration' => 0,
        ]);

        $this->withCredentials()->withHeader('Origin', self::WEBSITE);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function browse(string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');

        $response = str_starts_with($uri, '/api/')
            ? $this->json($method, $uri, $data)
            : $this->call($method, $uri, $data, $this->prepareCookiesForRequest());

        if ($cookie = $response->getCookie(config('session.cookie'))) {
            $this->withCookie($cookie->getName(), $cookie->getValue());
        }

        return $response;
    }

    private function signIn(string $email, mixed $password = self::PASSWORD): TestResponse
    {
        return $this->browse('POST', '/api/login', ['email' => $email, 'password' => $password]);
    }

    private function sessionId(): string
    {
        return $this->defaultCookies[config('session.cookie')];
    }
}
