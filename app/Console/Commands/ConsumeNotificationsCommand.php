<?php

namespace App\Console\Commands;

use App\Services\EventConsume\NotificationsConsumer;
use Illuminate\Console\Command;

class ConsumeNotificationsCommand extends Command
{
    protected $signature = 'consume:notifications {--batch-size=10 : Number of messages to fetch per batch}';

    protected $description = 'Start the NATS JetStream notification consumer';

    public function __construct(
        private readonly NotificationsConsumer $consumer,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $batchSize = (int) $this->option('batch-size');

        $this->info('Starting notification consumer...');
        $this->info(sprintf(
            '  Stream: %s | Consumer: %s | Batch: %d',
            config('nats.stream'),
            config('nats.consumer_name'),
            $batchSize,
        ));

        // Register signal handlers for graceful shutdown
        if (extension_loaded('pcntl')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn () => $this->consumer->shutdown());
            pcntl_signal(SIGINT, fn () => $this->consumer->shutdown());
        }

        try {
            $this->consumer->consume($batchSize);
        } catch (\Throwable $e) {
            $this->error('Consumer failed: ' . $e->getMessage());
            return Command::FAILURE;
        }

        $this->info('Consumer stopped gracefully.');
        return Command::SUCCESS;
    }
}
