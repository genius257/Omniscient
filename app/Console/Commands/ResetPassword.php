<?php

namespace App\Console\Commands;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Rescue for a locked-out account when no mail server is configured.
 * In Docker: docker exec -it omniscient artisan omniscient:reset-password <email>
 */
class ResetPassword extends Command
{
    use PasswordValidationRules;

    protected $signature = 'omniscient:reset-password
        {email : The email address of the account}
        {--generate : Generate a random password and print it instead of asking for one}';

    protected $description = 'Set a new password for an account, for example a locked-out admin';

    public function handle(): int
    {
        $email = (string) $this->argument('email');

        if (config('fortify.lowercase_usernames')) {
            $email = Str::lower($email);
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error('No account uses that email address.');

            return self::FAILURE;
        }

        if ($this->option('generate')) {
            $password = Str::password(20);
        } else {
            $password = (string) $this->secret('New password');

            $validator = Validator::make(
                ['password' => $password, 'password_confirmation' => (string) $this->secret('Confirm the new password')],
                ['password' => $this->passwordRules()],
            );

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $error) {
                    $this->components->error($error);
                }

                return self::FAILURE;
            }
        }

        $user->forceFill(['password' => $password])->save();

        $this->components->info("The password for {$user->email} has been changed.");

        if ($this->option('generate')) {
            $this->line("New password: {$password}");
        }

        return self::SUCCESS;
    }
}
