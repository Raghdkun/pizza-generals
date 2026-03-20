<?php

namespace App\Services\Notifications;

use App\DTOs\EventPayloadDTO;
use App\DTOs\NotificationChannel;
use App\DTOs\NotificationPayloadDTO;
use App\Events\NewNotificationEvent;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Services\EventConsume\AbstractHandler;
use Psr\Log\LoggerInterface;

class NotificationHandler extends AbstractHandler
{
    protected string $subjectPrefix = 'notification.v1.';

    public function __construct(
        LoggerInterface $logger,
        private readonly FirebaseMessagingService $firebase,
    ) {
        parent::__construct($logger);
    }

    public function handle(EventPayloadDTO $payload): void
    {
        if (!$payload->payload instanceof NotificationPayloadDTO) {
            $this->logger->warning('NotificationHandler received non-notification payload', [
                'event_id' => $payload->eventId,
            ]);
            return;
        }

        $notification = $payload->payload;

        foreach ($notification->userIds as $userId) {
            try {
                $this->processForUser($userId, $notification, $payload->subject);
            } catch (\Throwable $e) {
                $this->logger->error('Failed to process notification for user', [
                    'user_id' => $userId,
                    'event_id' => $payload->eventId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function processForUser(int $userId, NotificationPayloadDTO $notification, string $subject): void
    {
        Notification::create([
            'user_id' => $userId,
            'type' => $subject,
            'title' => $notification->title,
            'body' => $notification->body,
            'data' => array_filter([
                'redirect_url' => $notification->redirectUrl,
                ...$notification->data,
            ]),
        ]);

        if ($notification->channel === NotificationChannel::WEB || $notification->channel === NotificationChannel::BOTH) {
            event(new NewNotificationEvent(
                userId: $userId,
                type: $subject,
                title: $notification->title,
                body: $notification->body,
                data: $notification->data,
            ));
        }

        if ($notification->channel === NotificationChannel::MOBILE || $notification->channel === NotificationChannel::BOTH) {
            $tokens = DeviceToken::where('user_id', $userId)
                ->active()
                ->pluck('token')
                ->toArray();

            if (!empty($tokens)) {
                $this->firebase->sendToTokens(
                    tokens: $tokens,
                    title: $notification->title,
                    body: $notification->body,
                    data: $notification->data,
                );
            }
        }
    }
}
