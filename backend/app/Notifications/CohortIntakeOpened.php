<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CohortIntakeOpened extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $recipientName,
        private readonly string $institutionName,
        private readonly string $cohortName,
        private readonly string $startsOn,
        private readonly string $endsOn,
        private readonly ?string $closesAt = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontendUrl = rtrim((string) config('app.frontend_url', config('app.url')), '/');
        $deadlineLine = $this->closesAt
            ? "Submit your venture before **{$this->closesAt}** to secure your place in this cohort."
            : 'Submit your venture from your dashboard while this intake remains open.';

        return (new MailMessage)
            ->subject("{$this->institutionName}: {$this->cohortName} cohort intake is now open")
            ->greeting("Hello {$this->recipientName},")
            ->line("Good news! **{$this->institutionName}** has opened cohort intake for **{$this->cohortName}** ({$this->startsOn} to {$this->endsOn}).")
            ->line($deadlineLine)
            ->line('Sign in to your YERH dashboard, select this cohort when adding your venture, and get started on the Incubation Pathway.')
            ->action('Submit your venture', $frontendUrl.'/dashboard/workspace?tab=ventures')
            ->salutation("Warm regards,\nThe YERH Team");
    }
}
