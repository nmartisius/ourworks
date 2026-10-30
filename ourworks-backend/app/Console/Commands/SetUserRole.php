<?php

namespace App\Console\Commands;

use App\Models\User;
use App\UserRole;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('user:role {email : The account\'s email address} {role : user, moderator or admin}')]
#[Description('Set an account\'s role, e.g. to create the first admin')]
class SetUserRole extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $role = UserRole::tryFrom((string) $this->argument('role'));

        if ($role === null) {
            $this->error('The role must be one of: '.implode(', ', array_column(UserRole::cases(), 'value')).'.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', strtolower(trim((string) $this->argument('email'))))->first();

        if ($user === null || $user->isOrphanAccount()) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }

        $user->role = $role;
        $user->save();

        $this->info("{$user->email} is now {$role->value}.");

        return self::SUCCESS;
    }
}
