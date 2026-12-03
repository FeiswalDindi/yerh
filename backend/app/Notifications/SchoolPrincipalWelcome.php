<?php

namespace App\Notifications;

use App\Domain\Schools\SchoolKind;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class SchoolPrincipalWelcome extends Notification
{
    public function __construct(
        private readonly string $schoolName,
        private readonly string $kind,
        private readonly string $principalName,
        private readonly string $portalUrl,
        private readonly string $username,
        private readonly ?string $temporaryPassword = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $levelLabel = SchoolKind::label($this->kind);

        $mail = (new MailMessage)
            ->subject("{$this->schoolName} school portal is ready — Principal sign-in details")
            ->greeting("Hello {$this->principalName},")
            ->line("{$this->schoolName} ({$levelLabel}) has been onboarded and provisioned on the YERH Schools IOMAD learning portal.")
            ->line("Your dedicated school portal URL: {$this->portalUrl}")
            ->line("Principal / Headteacher login username: {$this->username}");

        if ($this->temporaryPassword) {
            $mail->line("Temporary password: {$this->temporaryPassword}")
                ->line('You will be asked to choose a new personal password the first time you sign in.');
        } else {
            $mail->line('Sign in using your existing IOMAD account password, or use "Forgotten your username or password?" on your school login page.');
        }

        return $mail
            ->action('Open your school portal', $this->portalUrl)
            ->line('From your school dashboard you can upload your school logo, create classes/departments, add Heads of Department and teachers, and bulk-upload students with their admission numbers and parent phone numbers.');
    }
}
