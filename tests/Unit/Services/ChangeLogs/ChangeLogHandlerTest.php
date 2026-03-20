<?php

namespace Tests\Unit\Services\ChangeLogs;

use App\DTOs\ChangeLogPayloadDTO;
use App\DTOs\EventPayloadDTO;
use App\DTOs\EventType;
use App\DTOs\NotificationChannel;
use App\DTOs\NotificationPayloadDTO;
use App\Services\ChangeLogs\ChangeLogHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class ChangeLogHandlerTest extends TestCase
{
    use RefreshDatabase;

    private LoggerInterface $logger;
    private ChangeLogHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->handler = new ChangeLogHandler($this->logger);
    }

    public function test_supports_changelog_subjects(): void
    {
        $this->assertTrue($this->handler->supports('change_log.v1.user.updated'));
        $this->assertTrue($this->handler->supports('change_log.v1.order.created'));
        $this->assertFalse($this->handler->supports('notification.v1.test'));
        $this->assertFalse($this->handler->supports('email.v1.test'));
    }

    public function test_handle_skips_non_changelog_payload(): void
    {
        $this->logger->expects($this->once())->method('warning');

        $payload = new EventPayloadDTO(
            eventId: 'evt_1',
            subject: 'change_log.v1.test',
            type: EventType::CHANGE_LOG,
            timestamp: now()->toIso8601String(),
            correlationId: 'corr_1',
            payload: new NotificationPayloadDTO(
                userIds: [1],
                title: 'Wrong',
                body: 'Wrong payload type',
                channel: NotificationChannel::WEB,
            ),
        );

        $this->handler->handle($payload);
    }

    public function test_handle_creates_changelog_record(): void
    {
        $user = \App\Models\User::factory()->create();

        $payload = new EventPayloadDTO(
            eventId: 'evt_2',
            subject: 'change_log.v1.user.updated',
            type: EventType::CHANGE_LOG,
            timestamp: now()->toIso8601String(),
            correlationId: 'corr_2',
            payload: new ChangeLogPayloadDTO(
                userId: $user->id,
                entityType: 'user',
                entityId: $user->id,
                action: 'updated',
                changes: ['name' => ['from' => 'Old', 'to' => 'New']],
                metadata: ['ip' => '127.0.0.1'],
            ),
        );

        $this->handler->handle($payload);

        $this->assertDatabaseCount('change_logs', 1);
        $this->assertDatabaseHas('change_logs', [
            'user_id' => $user->id,
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'action' => 'updated',
        ]);
    }

    public function test_handle_creates_changelog_with_null_user_id(): void
    {
        $payload = new EventPayloadDTO(
            eventId: 'evt_3',
            subject: 'change_log.v1.system.cleanup',
            type: EventType::CHANGE_LOG,
            timestamp: now()->toIso8601String(),
            correlationId: 'corr_3',
            payload: new ChangeLogPayloadDTO(
                userId: null,
                entityType: 'system',
                entityId: 0,
                action: 'cleanup',
                changes: [],
                metadata: [],
            ),
        );

        $this->handler->handle($payload);

        $this->assertDatabaseCount('change_logs', 1);
        $this->assertDatabaseHas('change_logs', [
            'user_id' => null,
            'entity_type' => 'system',
            'action' => 'cleanup',
        ]);
    }
}
