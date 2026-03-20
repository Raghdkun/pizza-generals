<?php

namespace App\Services\Emails;

use App\DTOs\EmailPayloadDTO;
use App\DTOs\EventPayloadDTO;
use App\Mail\GenericNotificationMail;
use App\Services\EventConsume\AbstractHandler;
use Illuminate\Support\Facades\Mail;
use Psr\Log\LoggerInterface;

class EmailHandler extends AbstractHandler
{
    protected string $subjectPrefix = 'email.v1.';

    public function __construct(LoggerInterface $logger)
    {
        parent::__construct($logger);
    }

    public function handle(EventPayloadDTO $payload): void
    {
        if (!$payload->payload instanceof EmailPayloadDTO) {
            $this->logger->warning('EmailHandler received non-email payload', [
                'event_id' => $payload->eventId,
            ]);
            return;
        }

        $email = $payload->payload;

        foreach ($email->recipients as $recipient) {
            try {
                $mailable = new GenericNotificationMail(
                    emailSubject: $email->subject,
                    emailBody: $email->body,
                    template: $email->template,
                    templateData: $email->templateData,
                );

                Mail::to($recipient)->queue($mailable);
            } catch (\Throwable $e) {
                $this->logger->error('Failed to queue email', [
                    'recipient' => $recipient,
                    'event_id' => $payload->eventId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
