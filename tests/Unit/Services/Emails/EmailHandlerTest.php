<?php

namespace Tests\Unit\Services\Emails;

use App\DTOs\EmailPayloadDTO;
use App\DTOs\EventPayloadDTO;
use App\DTOs\EventType;
use App\DTOs\NotificationChannel;
use App\DTOs\NotificationPayloadDTO;
use App\Mail\GenericNotificationMail;
use App\Services\Emails\EmailHandler;
use Illuminate\Support\Facades\Mail;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class EmailHandlerTest extends TestCase
{
    private LoggerInterface $logger;
    private EmailHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->handler = new EmailHandler($this->logger);
    }

    public function test_supports_email_subjects(): void
    {
        $this->assertTrue($this->handler->supports('email.v1.welcome'));
        $this->assertTrue($this->handler->supports('email.v1.newsletter'));
        $this->assertFalse($this->handler->supports('notification.v1.test'));
        $this->assertFalse($this->handler->supports('change_log.v1.test'));
    }

    public function test_handle_skips_non_email_payload(): void
    {
        $this->logger->expects($this->once())->method('warning');

        $payload = new EventPayloadDTO(
            eventId: 'evt_1',
            subject: 'email.v1.welcome',
            type: EventType::EMAIL,
            timestamp: now()->toIso8601String(),
            correlationId: 'corr_1',
            payload: new NotificationPayloadDTO(
                userIds: [1],
                title: 'Title',
                body: 'Body',
                channel: NotificationChannel::WEB,
            ),
        );

        $this->handler->handle($payload);
    }

    public function test_handle_queues_mail_for_each_recipient(): void
    {
        Mail::fake();

        $payload = new EventPayloadDTO(
            eventId: 'evt_2',
            subject: 'email.v1.welcome',
            type: EventType::EMAIL,
            timestamp: now()->toIso8601String(),
            correlationId: 'corr_2',
            payload: new EmailPayloadDTO(
                recipients: ['alice@example.com', 'bob@example.com'],
                subject: 'Welcome!',
                body: 'Welcome to our platform.',
            ),
        );

        $this->handler->handle($payload);

        Mail::assertQueued(GenericNotificationMail::class, 2);
        Mail::assertQueued(GenericNotificationMail::class, fn ($mail) => $mail->hasTo('alice@example.com'));
        Mail::assertQueued(GenericNotificationMail::class, fn ($mail) => $mail->hasTo('bob@example.com'));
    }

    public function test_handle_passes_template_data_to_mailable(): void
    {
        Mail::fake();

        $payload = new EventPayloadDTO(
            eventId: 'evt_3',
            subject: 'email.v1.newsletter',
            type: EventType::EMAIL,
            timestamp: now()->toIso8601String(),
            correlationId: 'corr_3',
            payload: new EmailPayloadDTO(
                recipients: ['user@example.com'],
                subject: 'Newsletter',
                body: 'Content here',
                template: 'emails.custom',
                templateData: ['name' => 'User'],
            ),
        );

        $this->handler->handle($payload);

        Mail::assertQueued(GenericNotificationMail::class, function ($mail) {
            return $mail->emailSubject === 'Newsletter'
                && $mail->template === 'emails.custom'
                && $mail->templateData === ['name' => 'User'];
        });
    }

    public function test_handle_isolates_errors_per_recipient(): void
    {
        Mail::fake();
        Mail::shouldReceive('to')
            ->once()
            ->with('bad@example.com')
            ->andThrow(new \RuntimeException('SMTP error'));
        Mail::shouldReceive('to')
            ->once()
            ->with('good@example.com')
            ->andReturnSelf();
        Mail::shouldReceive('queue')
            ->once();

        $this->logger->expects($this->once())->method('error');

        $payload = new EventPayloadDTO(
            eventId: 'evt_4',
            subject: 'email.v1.test',
            type: EventType::EMAIL,
            timestamp: now()->toIso8601String(),
            correlationId: 'corr_4',
            payload: new EmailPayloadDTO(
                recipients: ['bad@example.com', 'good@example.com'],
                subject: 'Test',
                body: 'Test body',
            ),
        );

        $this->handler->handle($payload);
    }
}
