<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesWebsiteSession;
use Tests\TestCase;

class UpdateMeTest extends TestCase
{
    use RefreshDatabase, UsesWebsiteSession;

    private const PHONE = '+233241234567';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => 'Ama Mensah',
            'email' => 'ama@example.com',
            'password' => self::PASSWORD,
        ]);

        $this->signIn('ama@example.com')->assertOk();
    }

    public function test_a_phone_number_is_saved_and_shown_in_one_format(): void
    {
        $expected = ['data' => [
            'name' => 'Ama Mensah',
            'email' => 'ama@example.com',
            'email_confirmed' => true,
            'phone' => self::PHONE,
        ]];

        foreach (['024 123 4567', '+233 24 123 4567'] as $typed) {
            $this->browse('PATCH', '/api/me', ['phone' => $typed])->assertOk()->assertExactJson($expected);
            $this->assertSame(self::PHONE, $this->user->refresh()->phone);
        }

        $this->browse('GET', '/api/me')->assertOk()->assertExactJson($expected);
    }

    public function test_the_number_cannot_be_read_in_the_database(): void
    {
        $this->browse('PATCH', '/api/me', ['phone' => '024 123 4567'])->assertOk();

        $stored = DB::table('users')->value('phone');

        $this->assertNotEmpty($stored);

        foreach ([$stored, base64_decode($stored)] as $text) {
            $this->assertStringNotContainsString('241234567', $text);
        }
    }

    #[DataProvider('refusedPhones')]
    public function test_a_wrong_number_is_refused_and_the_old_one_stays(mixed $phone): void
    {
        $this->user->update(['phone' => self::PHONE]);

        $this->browse('PATCH', '/api/me', ['name' => 'Changed', 'phone' => $phone])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors('phone')
            ->assertJsonPath('errors.phone', ['Enter a valid Ghana phone number']);

        $this->assertSame(self::PHONE, $this->user->refresh()->phone);
        $this->assertSame('Ama Mensah', $this->user->name);
    }

    public static function refusedPhones(): array
    {
        return [
            'too short' => ['0241'],
            'letters' => ['024 CALL NOW'],
            'foreign' => ['+447400123456'],
            'a number, not text' => [241234567],
            'a list' => [['0241234567']],
            'true' => [true],
        ];
    }

    public function test_an_empty_phone_removes_the_number(): void
    {
        foreach ([null, ''] as $empty) {
            $this->user->update(['phone' => self::PHONE]);

            $this->browse('PATCH', '/api/me', ['phone' => $empty])->assertOk()->assertJsonPath('data.phone', null);
            $this->assertNull($this->user->refresh()->phone);
        }
    }

    public function test_a_field_that_is_not_sent_stays_unchanged(): void
    {
        $this->browse('PATCH', '/api/me', ['phone' => self::PHONE])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ama Mensah');

        $this->browse('PATCH', '/api/me', ['name' => 'Ama Owusu'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ama Owusu')
            ->assertJsonPath('data.phone', self::PHONE);
    }

    public function test_a_name_cannot_be_empty_or_too_long(): void
    {
        foreach (['', null, ['Ama'], str_repeat('a', 256)] as $name) {
            $this->browse('PATCH', '/api/me', ['name' => $name])
                ->assertUnprocessable()
                ->assertOnlyJsonValidationErrors('name');
        }

        $this->assertSame('Ama Mensah', $this->user->refresh()->name);
    }

    public function test_only_the_signed_in_persons_name_and_phone_can_change(): void
    {
        $other = User::factory()->create(['phone' => '+233201234567']);
        $otherBefore = $other->refresh()->getRawOriginal();
        $before = $this->user->refresh()->getRawOriginal();

        $this->browse('PATCH', '/api/me', [
            'id' => $other->id,
            'phone' => self::PHONE,
            'email' => 'new@example.com',
            'password' => 'another-river-lamp-42',
            'email_verified_at' => null,
            'is_platform_admin' => true,
        ])->assertOk();

        $this->assertSame($otherBefore, $other->refresh()->getRawOriginal());

        $after = $this->user->refresh()->getRawOriginal();
        $changeable = array_flip(['phone', 'updated_at']);
        $this->assertSame(self::PHONE, $this->user->phone);
        $this->assertSame(array_diff_key($before, $changeable), array_diff_key($after, $changeable));
    }

    public function test_two_people_may_have_the_same_number(): void
    {
        User::factory()->create(['phone' => self::PHONE]);

        $this->browse('PATCH', '/api/me', ['phone' => self::PHONE])->assertOk();
    }

    public function test_a_phone_number_cannot_be_used_to_sign_in(): void
    {
        $this->user->update(['phone' => self::PHONE]);
        $this->browse('POST', '/api/logout')->assertNoContent();

        $this->signIn(self::PHONE)->assertUnprocessable();
        $this->browse('POST', '/api/login', ['phone' => self::PHONE, 'password' => self::PASSWORD])
            ->assertUnprocessable();
        $this->browse('GET', '/api/me')->assertUnauthorized();
    }

    public function test_a_signed_out_change_is_refused(): void
    {
        $this->browse('POST', '/api/logout')->assertNoContent();

        $this->browse('PATCH', '/api/me', ['phone' => self::PHONE])->assertUnauthorized();
        $this->assertNull($this->user->refresh()->phone);
    }
}
