<?php

namespace App\Console\Commands;

use App\Models\SuperAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class SetSuperAdminPassword extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'super-admin:set-password';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set the super admin password using a hidden prompt';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run this command in an interactive terminal to enter the password privately.');

            return self::FAILURE;
        }

        $password = $this->secret('New password for '.SuperAdmin::EMAIL, false);
        if (! is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72 || trim($password) === '') {
            $this->error('Use at least 12 characters and at most 72 bytes.');

            return self::FAILURE;
        }

        if ($password !== $this->secret('Confirm the new password', false)) {
            $this->error('The passwords did not match.');

            return self::FAILURE;
        }

        SuperAdmin::upsert([[
            'email' => SuperAdmin::EMAIL,
            'password' => Hash::make($password),
            'login_token_hash' => null,
            'login_session_hash' => null,
            'login_expires_at' => null,
        ]], ['email'], ['password', 'login_token_hash', 'login_session_hash', 'login_expires_at']);
        $this->info('Super admin password saved. Sign in to confirm by email.');

        return self::SUCCESS;
    }
}
