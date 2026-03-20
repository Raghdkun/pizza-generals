<?php

namespace App\Services\EventConsume;

use App\DTOs\EventPayloadDTO;
use App\Models\NotificationEvent;
use Basis\Nats\Consumer\Consumer;
use Basis\Nats\Message\Payload;
use Psr\Log\LoggerInterface;

class NotificationsConsumer
{
    private bool $running = true;

    public function __construct(
        private readonly NatsClientFactory $factory,
        private readonly EventRouter $router,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Start the blocking consumption loop.
     *
     * @param int $batchSize Number of messages to fetch per batch
     */
    public function consume(int $batchSize = 10): void
    {
        $this->running = true;

        $client = $this->factory->make();
        $stream = $this->factory->ensureStream($client);
        $consumer = $this->factory->ensureConsumer($stream);

        $consumer->setBatching($batchSize);
        $consumer->setExpires(5.0);
        $consumer->setDelay(0.5);
        $consumer->setIterations(PHP_INT_MAX);

        $this->logger->info('NATS consumer started', [
            'stream' => $stream->getName(),
            'consumer' => $consumer->getName(),
            'batch_size' => $batchSize,
        ]);

        $consumer->handle(
            function (Payload $payload, string $replyTo) {
                if (!$this->running) {
                    return;
                }

                $rawJson = $payload->body ?? '';
                if (empty($rawJson)) {
                    return;
                }

                $this->handleMessage($rawJson, $replyTo);
            },
            function () {
                // Empty handler — no messages to process
                if (!$this->running) {
                    throw new \RuntimeException('Consumer shutdown requested');
                }
            },
            true, // auto ack on success
        );
    }

    private function handleMessage(string $rawJson, string $replyTo): void
    {
        $eventId = md5($rawJson . $replyTo);

        // Idempotency check
        if (NotificationEvent::where('event_id', $eventId)->where('status', 'processed')->exists()) {
            $this->logger->debug('Skipping already processed event', ['event_id' => $eventId]);
            return;
        }

        // Record the event
        $event = NotificationEvent::updateOrCreate(
            ['event_id' => $eventId],
            [
                'subject' => '',
                'payload' => $rawJson,
                'status' => 'pending',
            ],
        );

        try {
            $dto = EventPayloadDTO::fromNatsMessage($rawJson, $eventId);
            $event->update(['subject' => $dto->subject]);

            $this->router->route($dto->subject, $dto);
            $event->markProcessed();
        } catch (\JsonException $e) {
            $event->markFailed('Invalid JSON: ' . $e->getMessage());
            $this->logger->error('Failed to parse NATS message', [
                'event_id' => $eventId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        } catch (\Throwable $e) {
            $event->markFailed($e->getMessage());
            $this->logger->error('Failed to process event', [
                'event_id' => $eventId,
                'subject' => $event->subject,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /** Signal the consumer to stop gracefully. */
    public function shutdown(): void
    {
        $this->running = false;
        $this->logger->info('NATS consumer shutdown requested');
    }
}
