<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ActivityRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ActivityRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_secrets_are_dropped_and_numbers_are_shortened(): void
    {
        $entry = app(ActivityRecorder::class)->record('user.changed', null, [
            'name' => 'Ama',
            'password' => 'quiet-river-lamp-42',
            'apiToken' => 'abc',
            'app_authentication_secret' => 'abc',
            'app_authentication_recovery_codes' => ['abc'],
            'phone' => ['from' => '+233241234567', 'to' => null],
            'payment' => ['accountNumber' => 1234567890, 'momo_number' => '12345', 'client_secret' => 'abc'],
        ])->fresh();

        $this->assertEquals([
            'name' => 'Ama',
            'phone' => ['from' => '***567', 'to' => null],
            'payment' => ['accountNumber' => '***890', 'momo_number' => '***'],
        ], $entry->changes);
    }

    public function test_a_web_request_records_the_person_and_the_address(): void
    {
        $user = User::factory()->create();
        Route::get('/record', fn (ActivityRecorder $activity) => $activity->record('user.changed', $user)->id);

        $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/record')->assertOk();

        $this->assertDatabaseHas('activity_log', [
            'user_id' => $user->id,
            'subject_type' => 'user',
            'subject_id' => $user->id,
            'ip_address' => '203.0.113.9',
            'changes' => null,
        ]);
    }
}
