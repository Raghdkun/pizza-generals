<?php

namespace App\Services\Notifications;

use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Psr\Log\LoggerInterface;

class FirebaseMessagingService
{
    private ?Messaging $messaging = null;

    public function __construct(
        private readonly string $credentials,
        private readonly string $projectId,
        private readonly bool $fcmEnabled,
        private readonly LoggerInterface $logger,
    ) {}

    public static function fromConfig(LoggerInterface $logger): self
    {
        return new self(
            credentials: (string) config('firebase.credentials', ''),
            projectId: (string) config('firebase.project_id', ''),
            fcmEnabled: (bool) config('firebase.fcm_enabled', false),
            logger: $logger,
        );
    }

    public function isEnabled(): bool
    {
        return $this->fcmEnabled;
    }

    /** Send a push notification to a single device token. */
    public function sendToToken(string $token, string $title, string $body, array $data = []): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        try {
            $messaging = $this->getMessaging();
            if ($messaging === null) {
                return;
            }

            $message = CloudMessage::fromArray([
                'token' => $token,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => array_map('strval', $data),
            ]);

            $messaging->send($message);
        } catch (\Throwable $e) {
            $this->logger->error('FCM send failed', [
                'token' => substr($token, 0, 10) . '...',
                'title' => $title,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Send a push notification to multiple device tokens. */
    public function sendToTokens(array $tokens, string $title, string $body, array $data = []): void
    {
        if (!$this->isEnabled() || empty($tokens)) {
            return;
        }

        try {
            $messaging = $this->getMessaging();
            if ($messaging === null) {
                return;
            }

            $message = CloudMessage::new()
                ->withNotification(Notification::create($title, $body))
                ->withData(array_map('strval', $data));

            $messaging->sendMulticast($message, $tokens);
        } catch (\Throwable $e) {
            $this->logger->error('FCM multicast send failed', [
                'token_count' => count($tokens),
                'title' => $title,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function getMessaging(): ?Messaging
    {
        if ($this->messaging !== null) {
            return $this->messaging;
        }

        if (!file_exists($this->credentials)) {
            $this->logger->error('Firebase credentials file not found', [
                'path' => $this->credentials,
            ]);
            return null;
        }

        $this->messaging = (new Factory())
            ->withServiceAccount($this->credentials)
            ->createMessaging();

        return $this->messaging;
    }
}
