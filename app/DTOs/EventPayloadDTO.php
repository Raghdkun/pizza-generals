<?php

namespace App\DTOs;

readonly class EventPayloadDTO
{
    public function __construct(
        public string $eventId,
        public string $subject,
        public EventType $type,
        public string $timestamp,
        public string $correlationId,
        public NotificationPayloadDTO|EmailPayloadDTO|ChangeLogPayloadDTO $payload,
        public array $meta = [],
    ) {}

    /**
     * Deserialize a raw NATS message JSON string into an EventPayloadDTO.
     *
     * @throws \InvalidArgumentException
     * @throws \JsonException
     */
    public static function fromNatsMessage(string $json, string $eventId = ''): self
    {
        $raw = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $subject = $raw['subject'] ?? '';
        $type = EventType::fromSubject($subject);
        $data = $raw['data'] ?? [];
        $meta = $raw['meta'] ?? [];

        $innerPayload = match ($type) {
            EventType::NOTIFICATION => NotificationPayloadDTO::fromArray($data),
            EventType::EMAIL => EmailPayloadDTO::fromArray($data),
            EventType::CHANGE_LOG => ChangeLogPayloadDTO::fromArray($data, $subject),
        };

        return new self(
            eventId: $eventId ?: ($meta['correlation_id'] ?? uniqid('evt_', true)),
            subject: $subject,
            type: $type,
            timestamp: $meta['timestamp'] ?? now()->toIso8601String(),
            correlationId: $meta['correlation_id'] ?? '',
            payload: $innerPayload,
            meta: $meta,
        );
    }
}
