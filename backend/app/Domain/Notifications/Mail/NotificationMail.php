<?php

namespace App\Domain\Notifications\Mail;

use App\Domain\Notifications\Router\NotificationContent;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The e-mail fallback of a routed notification: the same title and words as
 * the push, in the recipient's language, with one button to the order or
 * report. Right-to-left for Arabic.
 */
final class NotificationMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly NotificationContent $notification,
        public readonly string $language,
    ) {
        $this->locale($language);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->notification->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notification', with: [
            'title' => $this->notification->title,
            'lines' => $this->notification->mailLines !== [] ? $this->notification->mailLines : [$this->notification->body],
            'actionUrl' => $this->notification->actionUrl,
            'actionLabel' => $this->notification->actionLabel,
            'rtl' => $this->language === 'ar',
            'signature' => __('notifications.mail.signature', ['app' => config('app.name')], $this->language),
        ]);
    }
}
