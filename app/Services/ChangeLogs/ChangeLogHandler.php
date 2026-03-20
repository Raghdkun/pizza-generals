<?php

namespace App\Services\ChangeLogs;

use App\DTOs\ChangeLogPayloadDTO;
use App\DTOs\EventPayloadDTO;
use App\Models\ChangeLog;
use App\Services\EventConsume\AbstractHandler;
use Psr\Log\LoggerInterface;

class ChangeLogHandler extends AbstractHandler
{
    protected string $subjectPrefix = 'change_log.v1.';

    public function __construct(LoggerInterface $logger)
    {
        parent::__construct($logger);
    }

    public function handle(EventPayloadDTO $payload): void
    {
        if (!$payload->payload instanceof ChangeLogPayloadDTO) {
            $this->logger->warning('ChangeLogHandler received non-changelog payload', [
                'event_id' => $payload->eventId,
            ]);
            return;
        }

        $changeLog = $payload->payload;

        try {
            ChangeLog::create([
                'user_id' => $changeLog->userId,
                'entity_type' => $changeLog->entityType,
                'entity_id' => $changeLog->entityId,
                'action' => $changeLog->action,
                'changes' => $changeLog->changes,
                'metadata' => $changeLog->metadata,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to create change log', [
                'event_id' => $payload->eventId,
                'entity_type' => $changeLog->entityType,
                'entity_id' => $changeLog->entityId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
