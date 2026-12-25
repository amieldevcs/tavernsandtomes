<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\CampaignInvitation;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
            // Only sent by the invitation page (/invitations/{token} in the Vue app).
            'invitation_token' => ['nullable', 'string', 'max:64'],
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => Hash::make($input['password']),
        ]);

        // Must happen here, before Fortify fires its Registered event: that event sends the
        // "verify your email" message, but only to users who are not verified yet.
        if ($this->provesEmail($input['invitation_token'] ?? null, $user->email)) {
            $user->markEmailAsVerified();
        }

        return $user;
    }

    /**
     * An invitation token is only ever sent to the invited address, so whoever has it can read
     * that mailbox. That is the same proof a verification link gives, so asking again is pointless.
     *
     * It only counts for a pending invitation to THIS email. Anything else is not an error: the
     * account is created as usual and has to verify the normal way.
     */
    private function provesEmail(?string $token, string $email): bool
    {
        return $token !== null && CampaignInvitation::query()
            ->pending()
            ->where('token', $token)
            ->where('email', mb_strtolower($email)) // invitation emails are stored lowercase
            ->exists();
    }
}
