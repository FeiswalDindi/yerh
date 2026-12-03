<?php

namespace App\Notifications;

use App\Domain\Schools\SchoolKind;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InstitutionOnboardingDecision extends Notification
{
    public function __construct(
        private readonly string $institutionName,
        private readonly string $decision,
        private readonly ?string $note = null,
        private readonly ?string $institutionSlug = null,
        private readonly ?string $kind = null,
        private readonly ?string $portalUrl = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->decision === 'approved') {
            if (SchoolKind::isSchool($this->kind)) {
                $mail = (new MailMessage)
                    ->subject("School onboarding approved: {$this->institutionName}")
                    ->greeting('Hello,')
                    ->line("Your school onboarding application for {$this->institutionName} has been approved.");

                if ($this->portalUrl) {
                    $mail->line("Reserved school portal address: {$this->portalUrl}");
                }

                if ($this->note) {
                    $mail->line("Reviewer note: {$this->note}");
                }

                return $mail
                    ->line('Our team will finalize your signed MOU and email your Principal/Headteacher sign-in credentials as soon as your IOMAD school portal is activated.');
            }

            $path = $this->institutionSlug
                ? '/account?institution='.rawurlencode($this->institutionSlug)
                : '/account';
            $mail = (new MailMessage)
                ->subject("Institution onboarding approved: {$this->institutionName}")
                ->greeting('Hello,')
                ->line("Your partner institution onboarding application for {$this->institutionName} has been approved.");

            if ($this->note) {
                $mail->line("Reviewer note: {$this->note}");
            }

            return $mail
                ->action('Open the Youth Entrepreneurship Resource Hub', url($path))
                ->line('Students and focal coordinators from your institution can now sign in and affiliate on the platform.');
        }

        $mail = (new MailMessage)
            ->subject("Update on your institution onboarding application: {$this->institutionName}")
            ->greeting('Hello,')
            ->line("Your partner institution onboarding application for {$this->institutionName} could not be approved at this time.");

        if ($this->note) {
            $mail->line("Reason: {$this->note}");
        }

        return $mail
            ->action('Contact the team', url('/contact?topic=Partnership'))
            ->line('You may reply via our contact page if you would like to update your details and reapply.');
    }
}
