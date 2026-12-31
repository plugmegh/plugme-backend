<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Support\SignInLock;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    /**
     * Signs a person in with a new session id, which the guard creates.
     *
     * A wrong password and an unknown email get the same answer.
     */
    public function store(LoginRequest $request, SignInLock $lock): UserResource
    {
        $guard = Auth::guard('web');

        $signedIn = $lock->attempt(
            $request->validated('email'),
            $request->ip(),
            fn () => $guard->attempt($request->validated()),
        );

        if (! $signedIn) {
            throw ValidationException::withMessages([
                'email' => 'The email or password is not correct.',
            ]);
        }

        return new UserResource($guard->user());
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
