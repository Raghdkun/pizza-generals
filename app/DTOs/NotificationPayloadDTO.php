<?php

namespace App\DTOs;

readonly class NotificationPayloadDTO
{
    /**
     * @param int[] $userIds
     * @param array<string, mixed> $data
     */
    public function __construct(
        public array $userIds,
        public string $title,
        public string $body,
        public NotificationChannel $channel,
        public array $data = [],
        public ?string $redirectUrl = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $userIds = isset($data['user_id'])
            ? [(int) $data['user_id']]
            : array_map('intval', $data['user_ids'] ?? []);

        return new self(
            userIds: $userIds,
            title: $data['title'] ?? '',
            body: $data['message'] ?? $data['body'] ?? '',
            channel: NotificationChannel::from($data['type'] ?? 'web'),
            data: $data['data'] ?? [],
            redirectUrl: $data['redirect_url'] ?? null,
        );
    }
}
