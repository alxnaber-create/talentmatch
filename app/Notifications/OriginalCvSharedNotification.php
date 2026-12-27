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
        public readonly string $recipientLocale = 'fr',
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = in_array($this->recipientLocale, ['fr', 'en', 'de', 'es'], true) ? $this->locale : 'en';
        $expiry = $this->expiresAt
            ? \Illuminate\Support\Carbon::parse($this->expiresAt)->locale($locale)->translatedFormat('d F Y H:i')
            : __('notifications.expires', [], $locale);

        return (new MailMessage)
            ->subject(__('notifications.cv_subject', [], $locale))
            ->greeting(__('notifications.greeting', [], $locale))
            ->line(__('notifications.interest', [], $locale))
            ->line(__('notifications.company', ['company' => $this->companyName], $locale))
            ->line(__('notifications.job', ['job' => $this->jobTitle], $locale))
            ->line(__('notifications.authorized', [], $locale))
            ->line(__('notifications.expires', ['date' => $expiry], $locale))
            ->action(__('notifications.action', [], $locale), route('candidate.notifications.index'))
            ->line(__('notifications.withdraw', [], $locale));
    }
}
