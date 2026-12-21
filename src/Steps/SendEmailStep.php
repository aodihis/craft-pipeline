<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Mail\PipelineMessage;
use aodihis\craftpipeline\Services\Twig;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * Sends an email rendered from Twig templates via Laravel mail.
 */
final class SendEmailStep implements Step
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
        $recipients = $this->resolveRecipients($settings['to'] ?? null, $context);
        $subject = $this->resolveSubject($settings['subject'] ?? null, $context);
        $body = is_string($settings['body'] ?? null) ? $this->twig->render($settings['body'], $context) : '';
        $isHtml = (bool) ($settings['html'] ?? false);

        if ($context->dryRun) {
            return [
                'dryRun' => true,
                'to' => $recipients,
                'subject' => $subject,
                'body' => $body,
                'sent' => false,
            ];
        }

        Mail::to($recipients)->send(new PipelineMessage($subject, $body, $isHtml));

        return [
            'to' => $recipients,
            'subject' => $subject,
            'sent' => true,
        ];
    }

    /** @return list<string> */
    private function resolveRecipients(mixed $value, RunContext $context): array
    {
        $raw = match (true) {
            is_array($value) => $value,
            is_string($value) => explode(',', $this->twig->render($value, $context)),
            default => [],
        };

        $recipients = [];

        foreach ($raw as $item) {
            $email = is_string($item) ? trim(is_array($value) ? $this->twig->render($item, $context) : $item) : '';

            if ($email === '') {
                continue;
            }

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException("Invalid recipient email: {$email}.");
            }

            $recipients[] = $email;
        }

        if ($recipients === []) {
            throw new InvalidArgumentException('At least one recipient email is required.');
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
