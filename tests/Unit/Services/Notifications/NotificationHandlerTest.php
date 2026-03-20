<?php

namespace Tests\Unit\Services\Notifications;

use App\DTOs\ChangeLogPayloadDTO;
use App\DTOs\EventPayloadDTO;
use App\DTOs\EventType;
use App\DTOs\NotificationChannel;
use App\DTOs\NotificationPayloadDTO;
use App\Events\NewNotificationEvent;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Services\Notifications\FirebaseMessagingService;
use App\Services\Notifications\NotificationHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class NotificationHandlerTest extends TestCase
{
    use RefreshDatabase;

    private LoggerInterface $logger;
    private FirebaseMessagingService $firebase;
    private NotificationHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->firebase = $this->createMock(FirebaseMessagingService::class);
        $this->handler = new NotificationHandler($this->logger, $this->firebase);
    }

    public function test_supports_notification_subjects(): void
    {
        $this->assertTrue($this->handler->supports('notification.v1.order.created'));
        $this->assertTrue($this->handler->supports('notification.v1.user.welcome'));
        $this->assertFalse($this->handler->supports('email.v1.welcome'));
        $this->assertFalse($this->handler->supports('change_log.v1.user.updated'));
    }

    public function test_handle_skips_non_notification_payload(): void
    {
        $this->logger->expects($this->once())->method('warning');

        $payload = new EventPayloadDTO(
            eventId: 'evt_1',
            subject: 'notification.v1.test',
            type: EventType::NOTIFICATION,
            timestamp: now()->toIso8601String(),
            correlationId: 'corr_1',
            payload: new ChangeLogPayloadDTO(
                userId: 1,
                entityType: 'user',
                entityId: 1,
                action: 'updated',
                changes: [],
            ),
        );

        $this->handler->handle($payload);
    }

    public function test_handle_persists_notification_for_each_user(): void
    {
        Event::fake();

        $user1 = \App\Models\User::factory()->create();
        $user2 = \App\Models\User::factory()->create();

        $payload = $this->makeNotificationPayload(
            userIds: [$user1->id, $user2->id],
            channel: NotificationChannel::WEB,
        );

        $this->handler->handle($payload);

        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseHas('notifications', ['user_id' => $user1->id, 'title' => 'Test Title']);
        $this->assertDatabaseHas('notifications', ['user_id' => $user2->id, 'title' => 'Test Title']);
    }

    public function test_handle_broadcasts_for_web_channel(): void
    {
        Event::fake([NewNotificationEvent::class]);

        $user = \App\Models\User::factory()->create();

        $payload = $this->makeNotificationPayload(
            userIds: [$user->id],
            channel: NotificationChannel::WEB,
        );

        $this->handler->handle($payload);

        Event::assertDispatched(NewNotificationEvent::class, fn ($e) => $e->userId === $user->id);
    }

    public function test_handle_does_not_broadcast_for_mobile_only_channel(): void
    {
        Event::fake([NewNotificationEvent::class]);

        $user = \App\Models\User::factory()->create();

        $payload = $this->makeNotificationPayload(
            userIds: [$user->id],
            channel: NotificationChannel::MOBILE,
        );

        $this->handler->handle($payload);

        Event::assertNotDispatched(NewNotificationEvent::class);
    }

    public function test_handle_sends_firebase_for_mobile_channel(): void
    {
        Event::fake();

        $user = \App\Models\User::factory()->create();
        DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'fcm_token_123',
            'platform' => 'android',
            'is_active' => true,
        ]);

        $this->firebase->expects($this->once())
            ->method('sendToTokens')
            ->with(['fcm_token_123'], 'Test Title', 'Test Body', []);

        $payload = $this->makeNotificationPayload(
            userIds: [$user->id],
            channel: NotificationChannel::MOBILE,
        );

        $this->handler->handle($payload);
    }

    public function test_handle_broadcasts_and_sends_firebase_for_both_channel(): void
    {
        Event::fake([NewNotificationEvent::class]);

        $user = \App\Models\User::factory()->create();
        DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'fcm_token_456',
            'platform' => 'ios',
            'is_active' => true,
        ]);

        $this->firebase->expects($this->once())->method('sendToTokens');

        $payload = $this->makeNotificationPayload(
            userIds: [$user->id],
            channel: NotificationChannel::BOTH,
        );

        $this->handler->handle($payload);

        Event::assertDispatched(NewNotificationEvent::class);
    }

    public function test_handle_isolates_errors_per_user(): void
    {
        Event::fake();

        $user1 = \App\Models\User::factory()->create();
        $user2 = \App\Models\User::factory()->create();

        $this->logger->expects($this->once())->method('error');

        // Create handler with a firebase mock that throws on first call
        $firebase = $this->createMock(FirebaseMessagingService::class);
        $handler = new NotificationHandler($this->logger, $firebase);

        // user1 has inactive tokens only, so no firebase call; user2 has active token
        DeviceToken::create([
            'user_id' => $user2->id,
            'token' => 'bad_token',
            'platform' => 'android',
            'is_active' => true,
        ]);

        $firebase->expects($this->once())
            ->method('sendToTokens')
            ->willThrowException(new \RuntimeException('Firebase error'));

        $payload = $this->makeNotificationPayload(
            userIds: [$user1->id, $user2->id],
            channel: NotificationChannel::MOBILE,
        );

        $handler->handle($payload);

        // Both notifications should be persisted despite firebase error on user2
        $this->assertDatabaseCount('notifications', 2);
    }

    private function makeNotificationPayload(array $userIds, NotificationChannel $channel): EventPayloadDTO
    {
        return new EventPayloadDTO(
            eventId: 'evt_test',
            subject: 'notification.v1.test',
            type: EventType::NOTIFICATION,
            timestamp: now()->toIso8601String(),
            correlationId: 'corr_test',
            payload: new NotificationPayloadDTO(
                userIds: $userIds,
                title: 'Test Title',
                body: 'Test Body',
                channel: $channel,
                data: [],
                redirectUrl: null,
            ),
        );
    }
}
