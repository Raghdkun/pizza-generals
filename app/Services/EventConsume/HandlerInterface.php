<?php

namespace App\Services\EventConsume;

use App\DTOs\EventPayloadDTO;

interface HandlerInterface
{
    /** Process the given event payload. */
    public function handle(EventPayloadDTO $payload): void;

    /** Determine if this handler supports the given subject. */
    public function supports(string $subject): bool;
}
