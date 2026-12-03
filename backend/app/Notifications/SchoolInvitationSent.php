<?php

namespace App\Notifications;

use App\Domain\Schools\SchoolKind;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class SchoolInvitationSent extends Notification
{
    public function __construct(
        private readonly string $schoolName,
        private readonly string $kind,
        private readonly string $inviteUrl,
        private readonly ?string $contactName = null,
        private readonly ?string $preferredSubdomain = null,
        private readonly ?string $note = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $levelLabel = SchoolKind::label($this->kind);
        $greeting = $this->contactName ? "Hello {$this->contactName}," : 'Hello,';

        $mail = (new MailMessage)
            ->subject("Invitation to onboard {$this->schoolName} on YERH Schools")
            ->greeting($greeting)
            ->line("You have been invited by the Youth Entrepreneurship Resource Hub (YERH) team to onboard {$this->schoolName} ({$levelLabel}) onto our holiday homework and digital learning platform.")
            ->line('Once onboarded, your school receives its own dedicated portal subdomain where your Principal/Headteacher, Heads of Department, teachers, and students sign in directly — with students logging in using their admission number and parent phone number.');

        if ($this->preferredSubdomain) {
            $portalPreview = SchoolKind::buildPortalUrl($this->preferredSubdomain);
            $mail->line("Proposed school portal address: {$portalPreview}");
        }

        if ($this->note) {
            $mail->line("Message from YERH: {$this->note}");
        }

        return $mail
            ->action('Accept invitation & submit school details', $this->inviteUrl)
            ->line('This onboarding invitation link expires in 30 days. After you submit your school details and signed MOU, our team will provision your school portal and email your Principal/Headteacher login credentials.');
    }
}
