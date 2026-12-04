<?php

namespace App\Console\Commands;

use App\Actions\ReplaceSuperadminAction;
use App\Models\User;
use App\UserRole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class ReplaceSuperadminCommand extends Command
{
    protected $signature = 'sgsis:replace-superadmin {email : Email address of the provisional superadmin to retire}';

    protected $description = 'Retire a provisional superadmin account and create its replacement';

    public function handle(ReplaceSuperadminAction $replaceSuperadmin): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run this command in an interactive terminal.');

            return self::FAILURE;
        }

        $existingSuperadmin = User::query()
            ->whereRaw('LOWER(email) = ?', [Str::lower(trim((string) $this->argument('email')))])
            ->where('role', UserRole::Superadmin->value)
            ->first();

        if (! $existingSuperadmin instanceof User) {
            $this->error('No superadmin account matches that email address.');

            return self::FAILURE;
        }

        $this->warn('The selected account will lose all access. Its audit history will be preserved.');

        if (Str::lower(trim((string) $this->ask('Type the existing superadmin email to confirm'))) !== Str::lower($existingSuperadmin->email)) {
            $this->error('The confirmation email does not match. No changes were made.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Replacement full name'));
        $email = Str::lower(trim((string) $this->ask('Replacement email address')));
        $password = $this->secret('Replacement password');
        $passwordConfirmation = $this->secret('Confirm replacement password');

        if ($password !== $passwordConfirmation) {
            $this->error('The password confirmation does not match. No changes were made.');

            return self::FAILURE;
        }

        $validated = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::default()],
        ])->validate();

        $replacement = $replaceSuperadmin->handle(
            $existingSuperadmin,
            (string) $validated['name'],
            (string) $validated['email'],
            (string) $validated['password'],
        );
        $replacement->sendEmailVerificationNotification();

        $this->info('The provisional account has been retired, its history preserved, and the replacement Superadmin created. Verify the new email before signing in.');

        return self::SUCCESS;
    }
}
