<?php

namespace App\Console\Commands;

use App\Actions\ReplaceSuperadminAction;
use App\Models\User;
use App\UserRole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ReplaceSuperadminCommand extends Command
{
    private const OPERATIONAL_REPLACEMENT_CONFIRMATION = 'REMPLACER LE SUPERADMIN ACTIF';

    protected $signature = 'sgsis:replace-superadmin {email : Email address of the superadmin to replace} {--emergency : Allow replacing an operational superadmin after additional confirmation}';

    protected $description = 'Replace a provisional or explicitly authorized operational superadmin';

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

        $isOperational = $existingSuperadmin->email_verified_at !== null
            || $existingSuperadmin->two_factor_confirmed_at !== null;
        $emergencyReplacement = (bool) $this->option('emergency');

        if ($isOperational && ! $emergencyReplacement) {
            $this->error(
                'This Superadmin is already operational. Use --emergency to continue; no changes were made.',
            );

            return self::FAILURE;
        }

        $this->warn('The selected account will lose all access. Its audit history will be preserved.');

        if (Str::lower(trim((string) $this->ask('Type the existing superadmin email to confirm'))) !== Str::lower($existingSuperadmin->email)) {
            $this->error('The confirmation email does not match. No changes were made.');

            return self::FAILURE;
        }

        if (
            $isOperational
            && $this->ask('Type "REMPLACER LE SUPERADMIN ACTIF" to confirm') !== self::OPERATIONAL_REPLACEMENT_CONFIRMATION
        ) {
            $this->error('The emergency confirmation does not match. No changes were made.');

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
            $emergencyReplacement,
        );

        try {
            $replacement->sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $exception) {
            report($exception);
            $this->error(
                'Replacement is complete, but the verification email could not be sent. Do not rerun this command. After correcting SMTP, sign in with the replacement account and resend the link from the email verification page.',
            );

            return self::FAILURE;
        }

        $this->info('The old account has been retired and the replacement Superadmin created. Verify the new email before using privileged features.');

        return self::SUCCESS;
    }
}
