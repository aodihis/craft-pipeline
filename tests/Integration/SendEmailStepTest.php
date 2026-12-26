<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Mail\PipelineMessage;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use Illuminate\Support\Facades\Mail;

it('sends an email rendered from Twig templates via Laravel mail', function (): void {
    Mail::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'Notify editors',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'mail',
                'type' => 'sendEmail',
                'settings' => [
                    'to' => 'alice@example.com, bob@example.com',
                    'cc' => 'carol@example.com, dave@example.com',
                    'bcc' => 'audit@example.com',
                    'subject' => "Pipeline {{ manual.type }}\r\nAlert",
                    'body' => 'Triggered via {{ manual.type }}',
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($run->steps()->first()->output)
        ->toBe([
            'to' => ['alice@example.com', 'bob@example.com'],
            'cc' => ['carol@example.com', 'dave@example.com'],
            'bcc' => ['audit@example.com'],
            'subject' => 'Pipeline manual Alert',
            'sent' => true,
        ]);

    Mail::assertSent(
        PipelineMessage::class,
        static fn(PipelineMessage $mail): bool => (
            $mail->hasTo('alice@example.com')
            && $mail->hasTo('bob@example.com')
            && $mail->hasCc('carol@example.com')
            && $mail->hasCc('dave@example.com')
            && $mail->hasBcc('audit@example.com')
            && $mail->envelope()->subject === 'Pipeline manual Alert'
            && $mail->body === 'Triggered via manual'
            && $mail->content()->htmlString === 'Triggered via manual'
        ),
    );
});

it('rejects missing or invalid recipients and empty subjects', function (array $settings, string $message): void {
    Mail::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'Invalid mail',
        'enabled' => true,
        'steps' => [['handle' => 'mail', 'type' => 'sendEmail', 'settings' => $settings]],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->run($trigger);

    expect($run->status)->toBe(RunStatus::Failed)->and($run->error)->toBe($message);
    Mail::assertNothingSent();
})->with([
    'missing recipients' => [['subject' => 'Hi'], 'At least one recipient email is required.'],
    'invalid recipient' => [['to' => 'not-an-email', 'subject' => 'Hi'], 'Invalid recipient email: not-an-email.'],
    'invalid cc recipient' => [
        ['to' => 'alice@example.com', 'cc' => 'bad-cc', 'subject' => 'Hi'],
        'Invalid recipient email: bad-cc.',
    ],
    'invalid bcc recipient' => [
        ['to' => 'alice@example.com', 'bcc' => 'bad-bcc', 'subject' => 'Hi'],
        'Invalid recipient email: bad-bcc.',
    ],
    'missing subject' => [['to' => 'alice@example.com', 'subject' => '   '], 'Email subject is required.'],
]);

it('previews the email without sending on dry run', function (): void {
    Mail::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'Dry run mail',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'mail',
                'type' => 'sendEmail',
                'settings' => [
                    'to' => ['alice@example.com'],
                    'cc' => 'carol@example.com',
                    'subject' => 'Hello',
                    'body' => 'Preview body',
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $run = app(Runner::class)->dryRun($trigger);

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($run->steps()->first()->output)
        ->toBe([
            'dryRun' => true,
            'to' => ['alice@example.com'],
            'cc' => ['carol@example.com'],
            'bcc' => [],
            'subject' => 'Hello',
            'body' => 'Preview body',
            'sent' => false,
        ]);

    Mail::assertNothingSent();
});

it('escapes plain text with line breaks by default and sends raw HTML when html is true', function (): void {
    Mail::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'HTML and plain mail',
        'enabled' => true,
        'steps' => [
            ['handle' => 'recipient', 'type' => 'transform', 'settings' => ['value' => 'twig@example.com']],
            [
                'handle' => 'plain_mail',
                'type' => 'sendEmail',
                'settings' => [
                    'to' => '{{ recipient.data.value }}',
                    'subject' => 'Plain test',
                    'body' => "<b>Hello</b>\nLine 2",
                ],
            ],
            [
                'handle' => 'html_mail',
                'type' => 'sendEmail',
                'settings' => [
                    'to' => '{{ recipient.data.value }}',
                    'subject' => 'HTML test',
                    'body' => '<h1>Hello</h1><p>World</p>',
                    'html' => true,
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    expect($run->status)->toBe(RunStatus::Succeeded);

    Mail::assertSent(
        PipelineMessage::class,
        static fn(PipelineMessage $mail): bool => (
            $mail->envelope()->subject === 'Plain test'
            && $mail->hasTo('twig@example.com')
            && str_contains((string) $mail->content()->htmlString, '&lt;b&gt;Hello&lt;/b&gt;<br />')
        ),
    );

    Mail::assertSent(
        PipelineMessage::class,
        static fn(PipelineMessage $mail): bool => (
            $mail->envelope()->subject === 'HTML test'
            && $mail->content()->htmlString === '<h1>Hello</h1><p>World</p>'
        ),
    );
});

it('auto-escapes interpolated Twig values in HTML emails while keeping template markup intact', function (): void {
    Mail::fake();

    $pipeline = Pipeline::query()->create([
        'name' => 'Safe HTML mail',
        'enabled' => true,
        'steps' => [
            ['handle' => 'untrusted', 'type' => 'transform', 'settings' => ['value' => '<script>alert(1)</script>']],
            [
                'handle' => 'html_mail',
                'type' => 'sendEmail',
                'settings' => [
                    'to' => 'alice@example.com',
                    'subject' => 'Safe HTML',
                    'body' => '<p>Hello {{ untrusted.data.value }}</p>',
                    'html' => true,
                ],
            ],
        ],
    ]);

    $run = app(Runner::class)->run($pipeline->triggers()->create(['type' => TriggerType::Manual]));

    expect($run->status)->toBe(RunStatus::Succeeded);

    Mail::assertSent(
        PipelineMessage::class,
        static fn(PipelineMessage $mail): bool => (
            $mail->content()->htmlString === '<p>Hello &lt;script&gt;alert(1)&lt;/script&gt;</p>'
        ),
    );
});
