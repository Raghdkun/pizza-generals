<?php

namespace App\DTOs;

readonly class ChangeLogPayloadDTO
{
    /**
     * @param array<string, array{from: mixed, to: mixed}> $changes
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public ?int $userId,
        public string $entityType,
        public int $entityId,
        public string $action,
        public array $changes,
        public string $message = '',
        public array $metadata = [],
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $subject = ''): self
    {
        // Derive entity type and action from subject if possible (e.g. change_log.v1.user.updated)
        $parts = explode('.', $subject);
        $entityType = $data['entity_type'] ?? ($parts[2] ?? 'unknown');
        $action = $data['action'] ?? ($parts[3] ?? 'updated');

        return new self(
            userId: isset($data['user_id']) ? (int) $data['user_id'] : null,
            entityType: $entityType,
            entityId: (int) ($data['entity_id'] ?? $data['user_id'] ?? 0),
            action: $action,
            changes: $data['changes'] ?? [],
            message: $data['message'] ?? '',
            metadata: $data['metadata'] ?? [],
        );
    }
}
