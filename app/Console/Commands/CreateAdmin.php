<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\ActivityRecorder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * The only way to make an admin. There is no web page for it.
 */
#[Signature('admin:create')]
#[Description('Create a platform admin, or make an existing user one')]
class CreateAdmin extends Command
{
    public function handle(ActivityRecorder $activity): int
    {
        $email = Str::lower(text('Email', required: true, validate: fn (string $value) => $this->problem('email', $value, ['email', 'max:255'])));
        $user = User::firstWhere('email', $email);

        if ($user?->is_platform_admin) {
            $this->components->error('This person is already an admin. Nothing changed.');

            return self::FAILURE;
        }

        if ($user && ! confirm("{$email} already has an account. Make it an admin and replace its password?", default: false)) {
            $this->components->info('Nothing changed.');

            return self::FAILURE;
        }

        $name = $user->name ?? text('Name', required: true, validate: fn (string $value) => $this->problem('name', $value, ['max:255']));
        $password = password('Password', required: true, validate: fn (string $value) => $this->problem('password', $value, [Password::defaults()]));

        if (password('Repeat the password', required: true) !== $password) {
            $this->components->error('The passwords do not match. Nothing changed.');

            return self::FAILURE;
        }

        $this->save($user, $name, $email, $password, $activity);

        $this->components->info('Admin saved. Sign in at '.url('/admin').' now and set up the authenticator app. Until then, the password alone is enough to set it up.');

        return self::SUCCESS;
    }

    /**
     * The password of an existing account is replaced, because somebody else may
     * have registered the email or know the old password.
     */
    private function save(?User $user, string $name, string $email, string $password, ActivityRecorder $activity): void
    {
        DB::transaction(function () use ($user, $name, $email, $password, $activity) {
            $action = $user ? 'admin.promoted' : 'admin.created';
            $user ??= new User;

            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'is_platform_admin' => true,
            ])->save();

            $activity->record($action, $user);
        });
    }

    /**
     * @param  array<int, mixed>  $rules
     */
    private function problem(string $field, string $value, array $rules): ?string
    {
        return Validator::make([$field => $value], [$field => $rules])->errors()->first() ?: null;
    }
}
