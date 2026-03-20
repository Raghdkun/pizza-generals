<?php

namespace Tests\Unit\Mail;

use App\Mail\GenericNotificationMail;
use Tests\TestCase;

class GenericNotificationMailTest extends TestCase
{
    public function test_envelope_uses_provided_subject(): void
    {
        $mail = new GenericNotificationMail(
            emailSubject: 'Test Subject',
            emailBody: 'Test body content',
        );

        $envelope = $mail->envelope();

        $this->assertEquals('Test Subject', $envelope->subject);
    }

    public function test_content_uses_default_template_when_no_custom_template(): void
    {
        $mail = new GenericNotificationMail(
            emailSubject: 'Subject',
            emailBody: 'Body',
        );

        $content = $mail->content();

        $this->assertEquals('emails.notification', $content->view);
        $this->assertEquals(['emailBody' => 'Body'], $content->with);
    }

    public function test_content_falls_back_to_default_when_template_does_not_exist(): void
    {
        $mail = new GenericNotificationMail(
            emailSubject: 'Subject',
            emailBody: 'Body',
            template: 'nonexistent.template.view',
        );

        $content = $mail->content();

        $this->assertEquals('emails.notification', $content->view);
    }

    public function test_constructor_stores_all_properties(): void
    {
        $mail = new GenericNotificationMail(
            emailSubject: 'Sub',
            emailBody: 'Bod',
            template: 'custom.view',
            templateData: ['key' => 'val'],
        );

        $this->assertEquals('Sub', $mail->emailSubject);
        $this->assertEquals('Bod', $mail->emailBody);
        $this->assertEquals('custom.view', $mail->template);
        $this->assertEquals(['key' => 'val'], $mail->templateData);
    }
}
