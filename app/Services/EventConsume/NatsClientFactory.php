<?php

namespace App\Services\EventConsume;

use Basis\Nats\Client;
use Basis\Nats\Configuration;
use Basis\Nats\Consumer\Consumer;
use Basis\Nats\Stream\Stream;
use Exception;
use Psr\Log\LoggerInterface;

class NatsClientFactory
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly ?string $user,
        private readonly ?string $pass,
        private readonly ?string $token,
        private readonly string $streamName,
        private readonly string $consumerName,
        private readonly float $timeout,
        private readonly bool $reconnect,
        private readonly array $subjects,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Build a factory instance from Laravel config.
     */
    public static function fromConfig(): self
    {
        $url = parse_url(config('nats.url', 'nats://localhost:4222'));

        return new self(
            host: $url['host'] ?? config('nats.host', 'localhost'),
            port: (int) ($url['port'] ?? config('nats.port', 4222)),
            user: config('nats.user'),
            pass: config('nats.pass'),
            token: config('nats.token'),
            streamName: config('nats.stream', 'NOTIFICATIONS'),
            consumerName: config('nats.consumer_name', 'notification-consumer'),
            timeout: (float) config('nats.timeout', 1.0),
            reconnect: (bool) config('nats.reconnect', true),
            subjects: (array) config('nats.subjects', []),
            logger: app('log'),
        );
    }

    /** Create a new configured NATS client. */
    public function make(): Client
    {
        $configuration = new Configuration(
            host: $this->host,
            port: $this->port,
            user: $this->user,
            pass: $this->pass,
            token: $this->token,
            timeout: $this->timeout,
            reconnect: $this->reconnect,
        );

        return new Client(configuration: $configuration, logger: $this->logger);
    }

    /**
     * Ensure the JetStream stream exists, creating it if necessary.
     */
    public function ensureStream(Client $client): Stream
    {
        $stream = $client->getApi()->getStream($this->streamName);

        if (!$stream->exists()) {
            $stream->getConfiguration()->setSubjects($this->subjects);
            $stream->create();
            $this->logger?->info("Created NATS stream: {$this->streamName}");
        }

        return $stream;
    }

    /**
     * Ensure the durable consumer exists on the given stream.
     */
    public function ensureConsumer(Stream $stream): Consumer
    {
        $consumer = $stream->getConsumer($this->consumerName);

        if (!$consumer->exists()) {
            $consumer->create();
            $this->logger?->info("Created NATS consumer: {$this->consumerName}");
        }

        return $consumer;
    }

    /** Ping NATS to verify connectivity. */
    public function healthCheck(): bool
    {
        try {
            $client = $this->make();
            $client->ping();
            return true;
        } catch (Exception) {
            return false;
        }
    }
}
