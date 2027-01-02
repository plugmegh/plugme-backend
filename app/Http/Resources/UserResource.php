<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the website shows a signed-in person about their own account.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array{name: string, email: string, email_confirmed: bool, phone: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'email_confirmed' => $this->hasVerifiedEmail(),
            'phone' => $this->phone,
        ];
    }
}
