<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CohortWaitlistConfirmed extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $recipientName,
        private readonly string $cohortTitle,
        private readonly ?string $institutionName = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $greetingName = trim($this->recipientName) !== '' ? trim($this->recipientName) : 'Founder';
        $mail = (new MailMessage)
            ->subject("You're on the Early Access List — {$this->cohortTitle}")
            ->greeting("Hello {$greetingName},")
            ->line("Thank you for registering your interest in **{$this->cohortTitle}** on the Youth Entrepreneurship Resource Hub (YERH).")
            ->line('Cohort enrolment is coming soon! Institutional incubation cohorts open in structured windows managed directly by participating University and Innovation Hub administrators.');

        if ($this->institutionName) {
            $mail->line("Your preferred institution recorded: **{$this->institutionName}**.");
        }

        return $mail
            ->line('We have reserved your place on the priority alert list. The moment cohort applications open, you will receive an automated email with enrolment dates, mentor checkpoints, and next steps.')
            ->action('Explore YERH Incubation Pathway', url('/incubation-pathway'))
            ->line('In the meantime, feel free to explore our self-paced courses or connect with founders in YERH Community.');
    }
}
