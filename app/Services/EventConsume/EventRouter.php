<?php

namespace App\Services\EventConsume;

use App\DTOs\EventPayloadDTO;
use Illuminate\Support\Facades\Log;

class EventRouter
{
    /** @var HandlerInterface[] */
    private array $handlers = [];

    /** @param HandlerInterface[] $handlers */
    public function __construct(array $handlers = [])
    {
        foreach ($handlers as $handler) {
            $this->registerHandler($handler);
        }
    }

    /** Register a handler for event routing. */
    public function registerHandler(HandlerInterface $handler): void
    {
        $this->handlers[] = $handler;
    }

    /** Route an event payload to the appropriate handler. */
    public function route(string $subject, EventPayloadDTO $payload): void
    {
        foreach ($this->handlers as $handler) {
            if ($handler->supports($subject)) {
                try {
                    $handler->handle($payload);
                } catch (\Throwable $e) {
                    Log::error("Handler failed for subject [{$subject}]", [
                        'handler' => $handler::class,
                        'error' => $e->getMessage(),
                        'event_id' => $payload->eventId,
                    ]);
                    throw $e;
                }
                return;
            }
        }

        Log::warning("No handler found for subject: {$subject}", [
            'event_id' => $payload->eventId,
        ]);
    }
}
