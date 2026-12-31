<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Notifications\SignUpAttempted;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;

class RegisterController extends Controller
{
    private const MINIMUM_MICROSECONDS = 500_000;

    /**
     * Creates an account, or tells the owner of an existing one by email.
     *
     * The answer and the time it takes are the same in both cases, so nobody
     * can find out whether an email has an account.
     */
    public function __invoke(RegisterRequest $request, Timebox $timebox): JsonResponse
    {
        $timebox->call(fn () => $this->register($request->validated()), self::MINIMUM_MICROSECONDS);

        return response()->json(['message' => 'Check your email'], 202);
    }

    /**
     * @param  array{name: string, email: string, password: string}  $input
     */
    private function register(array $input): void
    {
        $user = User::createOrFirst(
            ['email' => $input['email']],
            ['name' => $input['name'], 'password' => Hash::make($input['password'])],
        );

        if ($user->wasRecentlyCreated) {
            $user->sendEmailVerificationNotification();
        } else {
            $user->notify(new SignUpAttempted);
        }
    }
}
