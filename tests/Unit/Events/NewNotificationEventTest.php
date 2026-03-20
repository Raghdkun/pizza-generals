<?php

namespace Tests\Unit\Events;

use App\Events\NewNotificationEvent;
use Illuminate\Broadcasting\PrivateChannel;
use PHPUnit\Framework\TestCase;

class NewNotificationEventTest extends TestCase
{
    public function test_broadcast_on_returns_correct_private_channel(): void
    {
        $event = new NewNotificationEvent(
            userId: 42,
            type: 'notification.v1.order',
            title: 'New Order',
            body: 'Your order has been placed.',
            data: ['order_id' => '123'],
        );

        $channels = $event->broadcastOn();

        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertEquals('private-App.Models.User.42', $channels[0]->name);
    }

    public function test_broadcast_as_returns_notification_new(): void
    {
        $event = new NewNotificationEvent(userId: 1, type: 'test', title: 'T', body: 'B');

        $this->assertEquals('notification.new', $event->broadcastAs());
    }

    public function test_broadcast_with_returns_structured_payload(): void
    {
        $event = new NewNotificationEvent(
            userId: 1,
            type: 'notification.v1.order',
            title: 'Title',
            body: 'Body',
            data: ['key' => 'value'],
        );

        $payload = $event->broadcastWith();

        $this->assertEquals('notification.v1.order', $payload['type']);
        $this->assertEquals('Title', $payload['title']);
        $this->assertEquals('Body', $payload['body']);
        $this->assertEquals(['key' => 'value'], $payload['data']);
        $this->assertArrayHasKey('timestamp', $payload);
    }

    public function test_default_data_is_empty_array(): void
    {
        $event = new NewNotificationEvent(userId: 1, type: 'test', title: 'T', body: 'B');

        $this->assertEquals([], $event->data);
    }
}
