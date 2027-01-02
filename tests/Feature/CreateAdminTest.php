<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'quiet-river-lamp-42';

    public function test_it_creates_an_admin_and_logs_it(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Email', 'Owner@Example.com')
            ->expectsQuestion('Name', 'Shop Owner')
            ->expectsQuestion('Password', self::PASSWORD)
            ->expectsQuestion('Repeat the password', self::PASSWORD)
            ->doesntExpectOutputToContain(self::PASSWORD)
            ->assertSuccessful();

        $admin = User::sole();
        $this->assertSame('owner@example.com', $admin->email);
        $this->assertSame('Shop Owner', $admin->name);
        $this->assertTrue($admin->is_platform_admin);
        $this->assertTrue($admin->hasVerifiedEmail());
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));

        $entry = ActivityLog::sole();
        $this->assertSame('admin.created', $entry->action);
        $this->assertSame('user', $entry->subject_type);
        $this->assertTrue($entry->subject->is($admin));
        $this->assertNull($entry->user_id);
        $this->assertNull($entry->ip_address);
        $this->assertStringNotContainsString(self::PASSWORD, $entry->toJson());
    }

    public function test_it_makes_an_existing_user_an_admin_with_a_new_password(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Ama', 'email' => 'ama@example.com']);

        $this->artisan('admin:create')
            ->expectsQuestion('Email', 'ama@example.com')
            ->expectsConfirmation('ama@example.com already has an account. Make it an admin and replace its password?', 'yes')
            ->expectsQuestion('Password', self::PASSWORD)
            ->expectsQuestion('Repeat the password', self::PASSWORD)
            ->assertSuccessful();

        $user->refresh();
        $this->assertSame('Ama', $user->name);
        $this->assertTrue($user->is_platform_admin);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertSame('admin.promoted', ActivityLog::sole()->action);
    }

    public function test_answering_no_changes_nothing(): void
    {
        $user = User::factory()->create(['email' => 'ama@example.com']);

        $this->artisan('admin:create')
            ->expectsQuestion('Email', 'ama@example.com')
            ->expectsConfirmation('ama@example.com already has an account. Make it an admin and replace its password?', 'no')
            ->assertFailed();

        $this->assertFalse($user->fresh()->is_platform_admin);
        $this->assertDatabaseEmpty('activity_log');
    }

    public function test_an_admin_is_left_alone(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'owner@example.com']);

        $this->artisan('admin:create')
            ->expectsQuestion('Email', 'owner@example.com')
            ->expectsOutputToContain('already an admin')
            ->assertFailed();

        $this->assertSame($admin->password, $admin->fresh()->password);
        $this->assertDatabaseEmpty('activity_log');
    }

    public function test_passwords_that_do_not_match_create_nobody(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Email', 'owner@example.com')
            ->expectsQuestion('Name', 'Shop Owner')
            ->expectsQuestion('Password', self::PASSWORD)
            ->expectsQuestion('Repeat the password', 'something-else-42')
            ->expectsOutputToContain('The passwords do not match.')
            ->assertFailed();

        $this->assertDatabaseEmpty('users');
    }

    public function test_a_common_password_is_refused(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Email', 'owner@example.com')
            ->expectsQuestion('Name', 'Shop Owner')
            ->expectsQuestion('Password', 'password')
            ->assertFailed();

        $this->assertDatabaseEmpty('users');
    }
}
