<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Mail\PipelineMessage;
use aodihis\craftpipeline\Services\Twig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * Sends an email rendered from Twig templates via Laravel mail.
 */
final class SendEmailStep extends BaseStep
{
    public function __construct(
        private readonly Twig $twig,
    ) {}

    public static function type(): string
    {
        return 'sendEmail';
    }

    public static function label(): string
    {
        return 'Send email';
    }

    public function run(RunContext $context, array $settings): array
    {
        $recipients = $this->parseEmails($settings['to'] ?? null, $context);

        if ($recipients === []) {
            throw new InvalidArgumentException('At least one recipient email is required.');
        }

        $cc = $this->parseEmails($settings['cc'] ?? null, $context);
        $bcc = $this->parseEmails($settings['bcc'] ?? null, $context);
        $subject = $this->resolveSubject($settings['subject'] ?? null, $context);
        $isHtml = (bool) ($settings['html'] ?? false);

        $body = is_string($settings['body'] ?? null)
            ? $this->twig->render($settings['body'], $context, escapeHtml: $isHtml)
            : '';

        if ($context->dryRun) {
            return [
                'dryRun' => true,
                'to' => $recipients,
                'cc' => $cc,
                'bcc' => $bcc,
                'subject' => $subject,
                'body' => $body,
                'sent' => false,
            ];
        }

        Mail::to($recipients)->cc($cc)->bcc($bcc)->send(new PipelineMessage($subject, $body, $isHtml));

        return [
            'to' => $recipients,
            'cc' => $cc,
            'bcc' => $bcc,
            'subject' => $subject,
            'sent' => true,
        ];
    }

    /** @return list<string> */
    private function parseEmails(mixed $value, RunContext $context): array
    {
        $source = Collection::wrap($value)
            ->filter(static fn(mixed $item): bool => is_string($item))
            ->implode(',');

        $recipients = [];

        foreach (explode(',', $this->twig->render($source, $context)) as $item) {
            $email = trim($item);

            if ($email === '') {
                continue;
            }

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException("Invalid recipient email: {$email}.");
            }

            $recipients[] = $email;
        }

        return $recipients;
    }

    private function resolveSubject(mixed $value, RunContext $context): string
    {
        $rendered = is_string($value) ? $this->twig->render($value, $context) : '';
        $subject = trim((string) preg_replace('/[\r\n]+/', replacement: ' ', subject: $rendered));

        if ($subject === '') {
            throw new InvalidArgumentException('Email subject is required.');
        }

        return $subject;
    }
}
