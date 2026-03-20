<?php

namespace Tests\Unit\Services\Notifications;

use App\Services\Notifications\FirebaseMessagingService;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\MulticastSendReport;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FirebaseMessagingServiceTest extends TestCase
{
    private LoggerInterface $logger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function test_is_enabled_returns_false_when_disabled(): void
    {
        $service = new FirebaseMessagingService(
            credentials: '/tmp/fake.json',
            projectId: 'test-project',
            fcmEnabled: false,
            logger: $this->logger,
        );

        $this->assertFalse($service->isEnabled());
    }

    public function test_is_enabled_returns_true_when_enabled(): void
    {
        $service = new FirebaseMessagingService(
            credentials: '/tmp/fake.json',
            projectId: 'test-project',
            fcmEnabled: true,
            logger: $this->logger,
        );

        $this->assertTrue($service->isEnabled());
    }

    public function test_send_to_token_does_nothing_when_disabled(): void
    {
        $this->logger->expects($this->never())->method('error');

        $service = new FirebaseMessagingService(
            credentials: '/tmp/fake.json',
            projectId: 'test-project',
            fcmEnabled: false,
            logger: $this->logger,
        );

        $service->sendToToken('token123', 'Title', 'Body');
    }

    public function test_send_to_tokens_does_nothing_when_disabled(): void
    {
        $this->logger->expects($this->never())->method('error');

        $service = new FirebaseMessagingService(
            credentials: '/tmp/fake.json',
            projectId: 'test-project',
            fcmEnabled: false,
            logger: $this->logger,
        );

        $service->sendToTokens(['token1', 'token2'], 'Title', 'Body');
    }

    public function test_send_to_tokens_does_nothing_with_empty_tokens(): void
    {
        $this->logger->expects($this->never())->method('error');

        $service = new FirebaseMessagingService(
            credentials: '/tmp/fake.json',
            projectId: 'test-project',
            fcmEnabled: true,
            logger: $this->logger,
        );

        $service->sendToTokens([], 'Title', 'Body');
    }

    public function test_send_to_token_logs_error_when_credentials_missing(): void
    {
        $this->logger->expects($this->once())
            ->method('error')
            ->with('Firebase credentials file not found', $this->anything());

        $service = new FirebaseMessagingService(
            credentials: '/nonexistent/path.json',
            projectId: 'test-project',
            fcmEnabled: true,
            logger: $this->logger,
        );

        $service->sendToToken('token123', 'Title', 'Body');
    }

    public function test_send_to_tokens_logs_error_when_credentials_missing(): void
    {
        $this->logger->expects($this->once())
            ->method('error')
            ->with('Firebase credentials file not found', $this->anything());

        $service = new FirebaseMessagingService(
            credentials: '/nonexistent/path.json',
            projectId: 'test-project',
            fcmEnabled: true,
            logger: $this->logger,
        );

        $service->sendToTokens(['token1'], 'Title', 'Body');
    }
}
