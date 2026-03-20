<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GenericNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $emailSubject,
        public readonly string $emailBody,
        public readonly ?string $template = null,
        public readonly array $templateData = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->emailSubject,
        );
    }

    public function content(): Content
    {
        if ($this->template && view()->exists($this->template)) {
            return new Content(
                view: $this->template,
                with: $this->templateData,
            );
        }

        return new Content(
            view: 'emails.notification',
            with: ['emailBody' => $this->emailBody],
        );
    }
}
