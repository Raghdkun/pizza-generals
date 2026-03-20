<?php

namespace App\DTOs;

readonly class EmailPayloadDTO
{
    /**
     * @param string[] $recipients
     * @param array<string, mixed> $templateData
     */
    public function __construct(
        public array $recipients,
        public string $subject,
        public string $body,
        public ?string $template = null,
        public array $templateData = [],
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $recipients = isset($data['email'])
            ? [(string) $data['email']]
            : ($data['recipients'] ?? []);

        return new self(
            recipients: $recipients,
            subject: $data['subject'] ?? $data['type'] ?? 'Notification',
            body: $data['newsletter_content'] ?? $data['body'] ?? $data['message'] ?? '',
            template: $data['template'] ?? null,
            templateData: $data['template_data'] ?? $data,
        );
    }
}
