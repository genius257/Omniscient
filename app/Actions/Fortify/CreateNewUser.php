<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\RegistrationMode;
use App\Enums\Role;
use App\Models\Invite;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private readonly Settings $settings) {}

    /**
     * Validate and create a newly registered user, honouring the install's registration mode.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $mode = $this->settings->registrationMode();

        if ($mode === RegistrationMode::Closed) {
            throw ValidationException::withMessages(['email' => __('Registration is closed.')]);
        }

        $token = $input['invite'] ?? null;
        $invite = Invite::findValid(is_string($token) ? $token : null);

        if ($mode === RegistrationMode::Invite && $invite === null) {
            throw ValidationException::withMessages(['email' => __('This invite link is invalid or has expired.')]);
        }

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input, $invite): User {
            $user = new User([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);
            $user->role = $invite === null ? Role::User : $invite->role;
            $user->save();

            $invite?->markUsedBy($user);

            return $user;
        });
    }
}
