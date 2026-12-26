<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OriginalCvSharedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $companyName,
        public readonly string $jobTitle,
        public readonly mixed $expiresAt,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expiry = $this->expiresAt
            ? \Illuminate\Support\Carbon::parse($this->expiresAt)->format('d/m/Y à H:i')
            : 'dans 7 jours';

        return (new MailMessage)
            ->subject('Votre CV original a été partagé sur TalentMatch')
            ->greeting('Bonjour,')
            ->line('Une entreprise a manifesté son intérêt pour votre candidature.')
            ->line('Entreprise : ' . $this->companyName)
            ->line('Offre concernée : ' . $this->jobTitle)
            ->line('Conformément à votre autorisation préalable, cette entreprise dispose maintenant d’un accès temporaire à votre CV original.')
            ->line('Cet accès expire le ' . $expiry . '.')
            ->action('Consulter mes notifications', route('candidate.notifications.index'))
            ->line('Vous pouvez retirer votre autorisation de partage depuis votre espace candidat. Le retrait bloque les accès futurs dans TalentMatch, mais ne permet pas de récupérer les copies déjà téléchargées.');
    }
}
