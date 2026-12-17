<?php

namespace App\Domain\Analytics\Automated;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The e-mail of an automated report: the headline lines in the
 * recipient's language, a button to the reports page, and the full
 * figures as an XLSX attachment. Right-to-left for Arabic.
 */
final class ReportMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly Digest $digest,
        public readonly string $language,
        public readonly ?string $xlsx,
    ) {
        $this->locale($language);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->digest->title);
    }

    public function content(): Content
    {
        $lines = $this->digest->lines;
        if ($this->xlsx !== null) {
            $lines[] = __('reports.automated.lines.attachment', [], $this->language);
        }

        return new Content(markdown: 'mail.automated-report', with: [
            'title' => $this->digest->title,
            'body' => $this->digest->body,
            'lines' => $lines,
            'actionUrl' => $this->digest->url,
            'actionLabel' => __('reports.automated.action', [], $this->language),
            'rtl' => $this->language === 'ar',
            'signature' => __('notifications.mail.signature', ['app' => config('app.name')], $this->language),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $bytes = $this->xlsx;
        if ($bytes === null) {
            return [];
        }

        return [
            Attachment::fromData(fn () => $bytes, $this->digest->fileName)
                ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ];
    }
}
