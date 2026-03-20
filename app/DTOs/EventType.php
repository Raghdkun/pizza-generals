<?php

namespace App\DTOs;

enum EventType: string
{
    case NOTIFICATION = 'notification';
    case EMAIL = 'email';
    case CHANGE_LOG = 'change_log';

    /** Return the NATS subject prefix for this event type. */
    public function subjectPrefix(): string
    {
        return match ($this) {
            self::NOTIFICATION => 'notification.v1.',
            self::EMAIL => 'email.v1.',
            self::CHANGE_LOG => 'change_log.v1.',
        };
    }

    /** Resolve an EventType from a NATS subject string. */
    public static function fromSubject(string $subject): self
    {
        foreach (self::cases() as $case) {
            if (str_starts_with($subject, $case->subjectPrefix())) {
                return $case;
            }
        }

        throw new \InvalidArgumentException("Unknown event subject: {$subject}");
    }
}
