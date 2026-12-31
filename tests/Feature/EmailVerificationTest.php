<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ConfirmEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const SEND = '/api/email/verification-notification';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => 'https://web.test']);
        $this->user = User::factory()->unverified()->create();
    }

    private function link(): string
    {
        return (new ConfirmEmail)->toMail($this->user)->actionUrl;
    }

    private function assertLinkGives(string $status, string $url): void
    {
        $this->get($url)->assertRedirect("https://web.test/email-confirmed?status={$status}");
    }

    public function test_the_link_confirms_the_email_without_signing_in(): void
    {
        $this->assertLinkGives('ok', $this->link());

        $this->assertTrue($this->user->fresh()->hasVerifiedEmail());
        $this->assertGuest();
    }

    public function test_a_second_use_keeps_the_first_confirmation_time(): void
    {
        $url = $this->link();
        $this->get($url);
        $confirmedAt = $this->user->fresh()->email_verified_at;

        $this->travel(1)->hours();
        $this->assertLinkGives('ok', $url);

        $this->assertEquals($confirmedAt, $this->user->fresh()->email_verified_at);
    }

    public function test_the_link_works_for_24_hours(): void
    {
        $url = $this->link();

        $this->travel(24 * 60 + 1)->minutes();
        $this->assertLinkGives('expired', $url);
        $this->assertFalse($this->user->fresh()->hasVerifiedEmail());

        $this->travelBack();
        $this->travel(24 * 60 - 1)->minutes();
        $this->assertLinkGives('ok', $url);
    }

    public function test_a_changed_link_confirms_nobody(): void
    {
        $other = User::factory()->unverified()->create();
        $url = $this->link();

        $this->assertLinkGives('expired', str_replace("/verify/{$this->user->id}/", "/verify/{$other->id}/", $url));
        $this->assertLinkGives('expired', str_replace("/verify/{$this->user->id}/", '/verify/abc/', $url));
        $this->assertLinkGives('expired', $url.'0');
        $this->assertLinkGives('expired', strtok($url, '?'));

        $this->assertSame(0, User::whereNotNull('email_verified_at')->count());
    }

    public function test_a_link_for_an_earlier_email_address_no_longer_works(): void
    {
        $url = $this->link();
        $this->user->update(['email' => 'changed@example.com']);

        $this->assertLinkGives('expired', $url);
        $this->assertFalse($this->user->fresh()->hasVerifiedEmail());
    }

    public function test_opening_a_link_is_limited(): void
    {
        $url = $this->link();

        for ($i = 0; $i < 10; $i++) {
            $this->assertLinkGives('ok', $url);
        }

        $this->get($url)->assertStatus(429);
    }

    public function test_a_signed_in_person_can_ask_for_a_new_link_three_times_an_hour(): void
    {
        Notification::fake();
        $this->actingAs($this->user);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson(self::SEND)->assertNoContent();
        }

        $this->postJson(self::SEND)->assertStatus(429);

        Notification::assertSentToTimes($this->user, ConfirmEmail::class, 3);
    }

    public function test_a_confirmed_person_gets_no_new_link(): void
    {
        Notification::fake();
        $this->user->markEmailAsVerified();

        $this->actingAs($this->user)->postJson(self::SEND)->assertNoContent();

        Notification::assertNothingSent();
    }

    public function test_a_signed_out_person_cannot_ask_for_a_link(): void
    {
        Notification::fake();

        $this->postJson(self::SEND)->assertUnauthorized();
        $this->post(self::SEND)->assertUnauthorized();

        Notification::assertNothingSent();
    }
}
