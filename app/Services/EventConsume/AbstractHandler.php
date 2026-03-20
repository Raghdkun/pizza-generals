<?php

namespace App\Services\EventConsume;

use App\DTOs\EventPayloadDTO;
use Psr\Log\LoggerInterface;

abstract class AbstractHandler implements HandlerInterface
{
    protected string $subjectPrefix = '';

    public function __construct(
        protected readonly LoggerInterface $logger,
    ) {}

    /** Check if the subject starts with this handler's prefix. */
    public function supports(string $subject): bool
    {
        return str_starts_with($subject, $this->subjectPrefix);
    }

    /** Process the event payload. */
    abstract public function handle(EventPayloadDTO $payload): void;
}
