<?php

namespace App\Notifications;

use App\Models\AccountRecoveryRequest as RecoveryRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use LogicException;

class VerifyAccountRecoveryContact extends Notification
{
    use Queueable;

    public function __construct(public RecoveryRequest $recoveryRequest) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function verificationUrl(): string
    {
        $expiresAt = $this->recoveryRequest->contact_verification_expires_at;

        if ($expiresAt === null) {
            throw new LogicException('The recovery request has no contact verification expiry.');
        }

        return URL::temporarySignedRoute(
            'account-recovery.verify-contact',
            $expiresAt,
            ['accountRecoveryRequest' => $this->recoveryRequest->getKey()],
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Vérification du nouveau courriel SGSIS')
            ->greeting('Bonjour,')
            ->line('Un Superadmin a approuvé une demande de récupération de compte SGSIS associée à ce courriel.')
            ->line('Confirmez que vous pouvez recevoir les messages à cette adresse en suivant le lien ci-dessous.')
            ->action('Vérifier cette adresse', $this->verificationUrl())
            ->line('Ce lien expire dans 30 minutes et ne peut être utilisé qu’une seule fois.')
            ->line('Si vous n’avez pas demandé cette récupération, ignorez ce message et contactez l’administration SGSIS.');
    }
}
