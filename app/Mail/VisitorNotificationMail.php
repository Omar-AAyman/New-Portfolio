<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent synchronously from terminating middleware.
 * Must not implement ShouldQueue: the production host has no queue worker,
 * so a queued mailable would never leave the jobs table.
 */
class VisitorNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $visit
     */
    public function __construct(public array $visit) {}

    public function envelope(): Envelope
    {
        $path = str_replace(["\r", "\n"], '', (string) ($this->visit['path'] ?? '/'));

        return new Envelope(
            subject: 'Portfolio visit: '.mb_substr($path, 0, 80),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.visitor_notification',
            with: ['visit' => $this->visit],
        );
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
