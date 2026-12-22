<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Mail\PipelineMessage;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\Entries\EntryTitleField;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StructuredTextResponse;
use Laravel\Ai\StructuredAnonymousAgent;

/**
 * Creates a minimal channel section and entry type for end-to-end pipeline flow tests.
 *
 * @return array{section: Section, type: EntryType}
 */
function flow_fixture(): array
{
    $layout = new FieldLayout(['type' => Entry::class]);
    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => [new EntryTitleField()],
        ]),
    ]);

    $type = new EntryType(['name' => 'Announcement', 'handle' => 'announcement']);
    $type->setFieldLayout($layout);
    EntryTypes::saveEntryType($type);

    $siteId = Sites::getPrimarySite()->id;

    $section = new Section([
        'name' => 'Announcements',
        'handle' => 'announcements',
        'type' => SectionType::Channel,
        'siteSettings' => [
            $siteId => new SectionSiteSettings([
                'siteId' => $siteId,
                'enabledByDefault' => true,
                'hasUrls' => false,
            ]),
        ],
    ]);

    $section->setEntryTypes([$type]);
    Sections::saveSection($section);

    return ['section' => $section, 'type' => $type];
}

it('chains HTTP request, AI text, authorless Create entry, and Send email with CC/BCC in one run and dry run', function (): void {
    Http::fake([
        'https://api.example.test/releases' => Http::response([
            'release' => ['version' => '2.4.0', 'notes' => 'Faster pipelines'],
        ], 200),
    ]);

    $aiResponse = static fn(): StructuredTextResponse => new StructuredTextResponse(
        ['headline' => 'Release 2.4.0 is live'],
        '{"headline":"Release 2.4.0 is live"}',
        new TextUsage(10, 5),
        new Meta('openai', 'gpt-test'),
    );

    StructuredAnonymousAgent::fake([$aiResponse(), $aiResponse()])->preventStrayPrompts();
    Mail::fake();

    ['section' => $section, 'type' => $type] = flow_fixture();

    $pipeline = Pipeline::query()->create([
        'name' => 'Release announcement',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'fetch',
                'type' => 'httpRequest',
                'settings' => ['method' => 'GET', 'url' => 'https://api.example.test/releases'],
            ],
            [
                'handle' => 'draft_copy',
                'type' => 'agent',
                'settings' => [
                    'prompt' => 'Announce {{ steps.fetch.body.release.version ?? "preview" }}: {{ steps.fetch.body.release.notes ?? "none" }}',
                    'schema' => [
                        'type' => 'object',
                        'properties' => ['headline' => ['type' => 'string']],
                        'required' => ['headline'],
                    ],
                ],
            ],
            [
                'handle' => 'create',
                'type' => 'createEntry',
                'settings' => [
                    'section' => $section->id,
                    'entryType' => $type->id,
                    'title' => '{{ steps.draft_copy.headline }}',
                ],
            ],
            [
                'handle' => 'notify',
                'type' => 'sendEmail',
                'settings' => [
                    'to' => 'editors@example.com',
                    'cc' => 'lead@example.com, qa@example.com',
                    'bcc' => 'archive@example.com',
                    'subject' => 'Draft ready: {{ steps.draft_copy.headline }}',
                    'body' => 'Entry ID: {{ steps.create.entryId ?? "dry-run" }}',
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);
    $dryRun = app(Runner::class)->dryRun($trigger);

    expect($dryRun->error)
        ->toBeNull()
        ->and($dryRun->status)
        ->toBe(RunStatus::Succeeded)
        ->and(Entry::find()->sectionId($section->id)->drafts()->status(null)->count())
        ->toBe(0);

    Mail::assertNothingSent();

    $run = app(Runner::class)->run($trigger);
    $steps = $run->steps()->orderBy('position')->get();
    $createdId = $steps[2]->output['entryId'];
    $created = Entry::find()->id($createdId)->drafts()->status(null)->one();

    expect($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and($steps)
        ->toHaveCount(4)
        ->and($created)
        ->toBeInstanceOf(Entry::class)
        ->and($created->title)
        ->toBe('Release 2.4.0 is live')
        ->and($created->getAuthorId())
        ->toBeNull()
        ->and($created->getIsDraft())
        ->toBeTrue();

    Mail::assertSent(
        PipelineMessage::class,
        static fn(PipelineMessage $mail): bool => (
            $mail->hasTo('editors@example.com')
            && $mail->hasCc('lead@example.com')
            && $mail->hasCc('qa@example.com')
            && $mail->hasBcc('archive@example.com')
            && $mail->envelope()->subject === 'Draft ready: Release 2.4.0 is live'
            && str_contains($mail->body, "Entry ID: {$createdId}")
        ),
    );
});
