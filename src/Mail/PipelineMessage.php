<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Email message sent by the Send email pipeline step.
 */
final class PipelineMessage extends Mailable
{
    public function __construct(
        public readonly string $mailSubject,
        public readonly string $body,
        public readonly bool $isHtml = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->isHtml ? $this->body : nl2br(e($this->body)));
    }
}
