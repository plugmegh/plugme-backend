<?php

namespace App\Filament\Admin\Auth;

use App\Support\SignInLock;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Admin sign-in: a password, then a code from an authenticator app.
 *
 * Wrong passwords are counted for an email and internet address pair. Wrong
 * codes are counted for the account, from any address: only someone who has the
 * password gets that far, and changing address must not give them more guesses.
 */
class SignIn extends Login
{
    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        $isCode = $this->isSubmittingMultiFactorChallenge();
        $email = $this->data['email'] ?? null;
        $response = null;
        $failure = null;

        $try = function () use ($isCode, &$response, &$failure): bool {
            try {
                $response = parent::authenticate();
            } catch (ValidationException $exception) {
                $failure = $exception;

                return false;
            }

            return $response !== null || (! $isCode && $this->isSubmittingMultiFactorChallenge());
        };

        try {
            app(SignInLock::class)->attempt(
                is_string($email) ? Str::lower($email) : '',
                $isCode ? null : request()->ip(),
                $try,
                $isCode ? 'admin-code' : 'admin-password',
            );
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 429) {
                throw $exception;
            }

            Notification::make()
                ->title('Too many tries')
                ->body('Wait '.config('auth.lockout.minutes').' minutes and try again.')
                ->danger()
                ->send();

            return null;
        }

        if ($failure) {
            throw $failure;
        }

        return $response;
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            'email' => Str::lower($data['email']),
            'password' => $data['password'],
        ];
    }
}
