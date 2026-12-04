<?php

namespace App\Notifications;

use App\Models\TwoFactorRecoveryRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use LogicException;

class ConfirmTwoFactorRecovery extends Notification
{
    use Queueable;

    public function __construct(public TwoFactorRecoveryRequest $recoveryRequest) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expiresAt = $this->recoveryRequest->confirmation_expires_at;

        if ($expiresAt === null) {
            throw new LogicException('The recovery request has no confirmation expiry.');
        }

        $url = URL::temporarySignedRoute(
            'two-factor-recovery.confirm',
            $expiresAt,
            ['twoFactorRecoveryRequest' => $this->recoveryRequest->getKey()],
        );

        return (new MailMessage)
            ->subject('Confirmez la récupération de votre second facteur')
            ->greeting('Bonjour,')
            ->line('Un Superadmin a approuvé votre demande de réinitialisation du second facteur.')
            ->line('Pour protéger votre compte, confirmez cette opération avec votre mot de passe actuel.')
            ->action('Confirmer la récupération', $url)
            ->line('Après confirmation, vous devrez configurer à nouveau la double authentification.')
            ->line('Si vous n’êtes pas à l’origine de cette demande, contactez immédiatement l’administration.');
    }
}
