<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CertificateDeliveryUpdated extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $courseTitle,
        private readonly string $status,
        private readonly string $destinationSummary,
        private readonly ?string $courierName = null,
        private readonly ?string $trackingNumber = null,
        private readonly ?string $courseUrl = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = match ($this->status) {
            'printing' => "Your printed certificate for {$this->courseTitle} is in production",
            'dispatched' => "Your YERH physical certificate has been dispatched — {$this->courseTitle}",
            'delivered' => "Physical certificate delivered — {$this->courseTitle}",
            default => "Physical certificate delivery request received — {$this->courseTitle}",
        };

        $headline = match ($this->status) {
            'printing' => "Good news! Your official printed YERH certificate for **{$this->courseTitle}** is now queued for printing and quality verification.",
            'dispatched' => "Your official printed YERH certificate for **{$this->courseTitle}** has been dispatched and is on its way to you (estimated delivery: 5–7 business days).",
            'delivered' => "Your printed YERH certificate for **{$this->courseTitle}** has been marked as delivered.",
            default => "We received your physical certificate delivery location for **{$this->courseTitle}**. Once all course modules are completed and your certificate is issued, printing and delivery typically takes 5–7 business days.",
        };

        $mail = (new MailMessage)
            ->subject($subject)
            ->line($headline)
            ->line("Delivery destination: **{$this->destinationSummary}**");

        if ($this->courierName || $this->trackingNumber) {
            $trackingLine = trim(implode(' · ', array_filter([
                $this->courierName ? "Courier: {$this->courierName}" : null,
                $this->trackingNumber ? "Tracking ref: {$this->trackingNumber}" : null,
            ])));
            if ($trackingLine !== '') {
                $mail->line($trackingLine);
            }
        }

        if ($this->courseUrl) {
            $mail->action('View course & certificate status', url($this->courseUrl));
        }

        return $mail;
    }

    public function toArray(object $notifiable): array
    {
        $summary = match ($this->status) {
            'printing' => "Your physical certificate for {$this->courseTitle} is now being printed.",
            'dispatched' => "Your physical certificate for {$this->courseTitle} was dispatched"
                .($this->courierName ? " via {$this->courierName}" : '')
                .($this->trackingNumber ? " (Ref: {$this->trackingNumber})" : '')
                .'.',
            'delivered' => "Your physical certificate for {$this->courseTitle} was marked delivered.",
            default => "Physical certificate shipping details saved for {$this->courseTitle} ({$this->destinationSummary}).",
        };

        return [
            'message' => $summary,
            'url' => $this->courseUrl ?? '/learn',
            'status' => $this->status,
            'course' => $this->courseTitle,
        ];
    }

    public function databaseType(object $notifiable): string
    {
        return 'certificate-delivery-updated';
    }
}
