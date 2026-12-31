<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ConfirmEmail;
use App\Notifications\SignUpAttempted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'quiet-river-lamp-42';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Sleep::fake();
    }

    private function register(array $input = []): TestResponse
    {
        return $this->postJson('/api/register', [
            'name' => 'Ama Mensah',
            'email' => 'ama@example.com',
            'password' => self::PASSWORD,
            ...$input,
        ]);
    }

    public function test_a_new_email_gets_an_unconfirmed_account_and_a_queued_confirmation(): void
    {
        $this->register(['email' => 'Ama@Example.com'])
            ->assertStatus(202)
            ->assertExactJson(['message' => 'Check your email']);

        $user = User::sole();

        $this->assertSame('Ama Mensah', $user->name);
        $this->assertSame('ama@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertGuest();

        Notification::assertSentToTimes($user, ConfirmEmail::class, 1);
        Notification::assertNotSentTo($user, SignUpAttempted::class);
        $this->assertInstanceOf(ShouldQueue::class, new ConfirmEmail);
    }

    public function test_an_existing_email_gets_the_same_answer_and_its_owner_is_told(): void
    {
        $new = $this->register(['email' => 'new@example.com']);
        $owner = User::factory()->create(['email' => 'ama@example.com', 'name' => 'Owner']);

        $existing = $this->register(['email' => 'AMA@example.com']);

        $this->assertSame($new->status(), $existing->status());
        $this->assertSame($new->content(), $existing->content());
        $this->assertGuest();
        $this->assertSame(2, User::count());

        $before = $owner->password;
        $owner->refresh();
        $this->assertSame('Owner', $owner->name);
        $this->assertSame($before, $owner->password);

        Notification::assertSentToTimes($owner, SignUpAttempted::class, 1);
        Notification::assertNotSentTo($owner, ConfirmEmail::class);
        $this->assertInstanceOf(ShouldQueue::class, new SignUpAttempted);
    }

    public function test_both_answers_are_held_back_to_the_same_time(): void
    {
        User::factory()->create(['email' => 'ama@example.com']);

        $this->register(['email' => 'new@example.com']);
        $this->register(['email' => 'ama@example.com']);

        Sleep::assertSleptTimes(2);
    }

    public function test_emails_use_the_configured_site_name_and_never_the_typed_name(): void
    {
        config(['app.name' => 'Test Site', 'app.frontend_url' => 'https://web.test']);
        $user = User::factory()->unverified()->create(['name' => 'Click evil.example']);

        $confirm = (string) (new ConfirmEmail)->toMail($user)->render();
        $attempted = (string) (new SignUpAttempted)->toMail($user)->render();

        foreach ([$confirm, $attempted] as $html) {
            $this->assertStringContainsString('Test Site', $html);
            $this->assertStringNotContainsString('evil.example', $html);
        }

        $this->assertStringContainsString("/api/email/verify/{$user->id}/", $confirm);
        $this->assertStringContainsString('https://web.test/sign-in', $attempted);
    }

    #[DataProvider('refusedInput')]
    public function test_bad_input_is_refused_on_its_field(array $input, string $field): void
    {
        $this->register($input)->assertStatus(422)->assertOnlyJsonValidationErrors($field);

        $this->assertSame(0, User::count());
        Notification::assertNothingSent();
    }

    public static function refusedInput(): array
    {
        return [
            'short password' => [['password' => 'x7-Kq2z'], 'password'],
            'common password' => [['password' => 'password123'], 'password'],
            'common password with capitals' => [['password' => 'PassWord123'], 'password'],
            'password longer than the hash reads' => [['password' => str_repeat('ab1-', 19)], 'password'],
            'password that is not text' => [['password' => ['a']], 'password'],
            'missing name' => [['name' => ''], 'name'],
            'wrong email' => [['email' => 'not-an-email'], 'email'],
            'email that is not text' => [['email' => ['a@example.com']], 'email'],
        ];
    }

    public function test_the_common_password_message_says_what_to_do(): void
    {
        $this->register(['password' => 'password123'])->assertJsonPath(
            'errors.password',
            ['This password is too common. Choose one that is harder to guess.'],
        );
    }

    public function test_extra_fields_are_ignored(): void
    {
        $this->register(['email_verified_at' => now()->toString(), 'is_platform_admin' => true])
            ->assertStatus(202);

        $user = User::sole();

        $this->assertNull($user->email_verified_at);
        $this->assertNotTrue($user->is_platform_admin);
    }

    public function test_one_email_is_limited_and_refused_passwords_do_not_count(): void
    {
        $this->register(['password' => 'password123'])->assertStatus(422);
        $this->register()->assertStatus(202);
        $this->register(['email' => 'AMA@example.com'])->assertStatus(202);
        $this->register()->assertStatus(202);

        $this->register(['email' => 'Ama@example.com'])->assertStatus(429);
        $this->register(['email' => 'other@example.com'])->assertStatus(202);
    }

    public function test_one_internet_address_is_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->register(['email' => "person{$i}@example.com"])->assertStatus(202);
        }

        $this->register(['email' => 'person10@example.com'])->assertStatus(429);
    }
}
