<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Tests\Concerns\UsesWebsiteSession;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase, UsesWebsiteSession;

    private const EMAIL = 'ama@example.com';

    private const WRONG = 'The email or password is not correct.';

    private const LOCKED = 'Too many tries. Wait 30 minutes or reset your password.';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => 'Ama Mensah',
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);
    }

    private function fail5Times(string $email = self::EMAIL): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->signIn($email, 'wrong')->assertUnprocessable();
        }
    }

    public function test_the_right_password_signs_in_and_shows_only_the_listed_fields(): void
    {
        $expected = ['data' => [
            'name' => 'Ama Mensah',
            'email' => self::EMAIL,
            'email_confirmed' => true,
            'phone' => null,
        ]];

        $this->signIn('Ama@Example.com')->assertOk()->assertExactJson($expected);
        $this->browse('GET', '/api/me')->assertOk()->assertExactJson($expected);
    }

    public function test_an_unconfirmed_person_may_sign_in(): void
    {
        $this->user->forceFill(['email_verified_at' => null])->save();

        $this->signIn(self::EMAIL)->assertOk()->assertJsonPath('data.email_confirmed', false);
    }

    public function test_a_wrong_password_and_an_unknown_email_get_the_same_answer(): void
    {
        $expected = ['message' => self::WRONG, 'errors' => ['email' => [self::WRONG]]];

        $this->signIn(self::EMAIL, 'wrong')->assertUnprocessable()->assertExactJson($expected);
        $this->signIn('nobody@example.com', 'wrong')->assertUnprocessable()->assertExactJson($expected);
        $this->browse('GET', '/api/me')->assertUnauthorized();
    }

    public function test_a_failure_takes_the_configured_minimum_time(): void
    {
        config(['auth.timebox_duration' => 500_000]);
        Sleep::fake();

        $this->signIn('nobody@example.com', 'wrong')->assertUnprocessable();

        Sleep::assertSleptTimes(1);
    }

    public function test_input_must_be_an_email_and_a_text_password(): void
    {
        $this->signIn('not-an-email')->assertJsonValidationErrors('email');
        $this->signIn(self::EMAIL, ['wrong'])->assertJsonValidationErrors('password');
        $this->signIn(self::EMAIL, '')->assertJsonValidationErrors('password');
    }

    public function test_five_failures_lock_out_even_the_right_password(): void
    {
        $this->fail5Times();

        $this->signIn(self::EMAIL)->assertTooManyRequests()->assertJsonPath('message', self::LOCKED);
        $this->signIn('AMA@example.com')->assertTooManyRequests();
        $this->browse('GET', '/api/me')->assertUnauthorized();
    }

    public function test_an_unknown_email_locks_in_the_same_way(): void
    {
        $this->fail5Times('nobody@example.com');

        $this->signIn('nobody@example.com')->assertTooManyRequests()->assertJsonPath('message', self::LOCKED);
    }

    public function test_the_lock_lasts_30_minutes_from_the_last_failure(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->signIn(self::EMAIL, 'wrong')->assertUnprocessable();
        }

        $this->travel(20)->minutes();
        $this->signIn(self::EMAIL, 'wrong')->assertUnprocessable();

        $this->travel(29)->minutes();
        $this->signIn(self::EMAIL)->assertTooManyRequests();

        $this->travel(2)->minutes();
        $this->signIn(self::EMAIL)->assertOk();
    }

    public function test_signing_in_clears_earlier_failures(): void
    {
        for ($round = 0; $round < 2; $round++) {
            for ($i = 0; $i < 4; $i++) {
                $this->signIn(self::EMAIL, 'wrong')->assertUnprocessable();
            }

            $this->signIn(self::EMAIL)->assertOk();
        }
    }

    public function test_a_lock_does_not_reach_other_emails_or_addresses(): void
    {
        $other = User::factory()->create(['password' => self::PASSWORD]);
        $this->fail5Times();

        $this->signIn($other->email)->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->signIn(self::EMAIL)->assertOk();
    }

    public function test_one_address_cannot_try_many_emails(): void
    {
        for ($i = 0; $i < 100; $i++) {
            if ($i % 25 === 0) {
                $this->travel(2)->minutes();
            }

            $this->signIn("person{$i}@example.com", 'wrong')->assertUnprocessable();
        }

        $this->travel(2)->minutes();
        $this->signIn(self::EMAIL)->assertTooManyRequests();
    }

    public function test_requests_from_one_address_are_limited_each_minute(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->signIn(self::EMAIL)->assertOk();
        }

        $this->signIn(self::EMAIL)->assertTooManyRequests();
    }

    public function test_signing_in_replaces_the_session_id(): void
    {
        $this->browse('GET', '/sanctum/csrf-cookie')->assertNoContent();
        $before = $this->sessionId();

        $this->signIn(self::EMAIL)->assertOk();

        $this->assertNotSame($before, $this->sessionId());
        $this->assertFalse(DB::table('sessions')->where('id', $before)->exists());
    }

    public function test_signing_out_ends_access_even_with_the_old_cookie(): void
    {
        $this->signIn(self::EMAIL);
        $old = $this->sessionId();

        $this->browse('POST', '/api/logout')->assertNoContent();
        $this->browse('GET', '/api/me')->assertUnauthorized();

        $this->withCookie(config('session.cookie'), $old);
        $this->browse('GET', '/api/me')->assertUnauthorized();
    }

    public function test_signed_out_calls_are_refused(): void
    {
        $this->browse('GET', '/api/me')->assertUnauthorized();
        $this->browse('POST', '/api/logout')->assertUnauthorized();
    }

    public function test_signing_in_works_only_from_the_website(): void
    {
        $this->withHeader('Origin', 'https://evil.test');

        $this->signIn(self::EMAIL)->assertForbidden();
        $this->assertFalse(Auth::guard('web')->check());
    }
}
