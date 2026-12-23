<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;

/**
 * Creates the first administrator on a new server, or gives an existing person access to
 * the admin panel. The password is typed at the prompt, so it never lands in the shell history.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'admin:create {email} {--name=Admin}';

    protected $description = 'Create an administrator, or set a new password for an existing one';

    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error('This is not a valid email address.');

            return self::FAILURE;
        }

        $password = password(
            label: "Password for {$email}",
            required: true,
            validate: fn (string $value): ?string => mb_strlen($value) < 8 ? 'Use at least 8 characters.' : null,
        );

        $admin = User::query()->firstOrNew(['email' => $email], ['name' => $this->option('name')]);
        $admin->forceFill(['password' => Hash::make($password), 'is_admin' => true])->save();

        $this->info($admin->wasRecentlyCreated ? "{$email} is now an administrator." : "{$email} has a new password and is an administrator.");

        return self::SUCCESS;
    }
}
