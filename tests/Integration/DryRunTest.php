<?php

declare(strict_types=1);

use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Http\Controllers\DryRunController;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Settings;
use aodihis\craftpipeline\Services\LoopGuard;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runner;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\Entries\EntryTitleField;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Creates a section and entry type for dry-run entry tests.
 *
 * @return array{section: Section, entryType: EntryType, author: User}
 */
function setup_dry_run_content(): array
{
    $layout = new FieldLayout(['type' => Entry::class]);
    $layout->setTabs([
        new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Content',
            'elements' => [new EntryTitleField()],
        ]),
    ]);

    $entryType = new EntryType(['name' => 'Dry Article', 'handle' => 'dryArticle']);
    $entryType->setFieldLayout($layout);
    EntryTypes::saveEntryType($entryType);

    $site = Sites::getPrimarySite();

    $section = new Section([
        'name' => 'Dry Blog',
        'handle' => 'dryBlog',
        'type' => SectionType::Channel,
        'siteSettings' => [
            $site->id => new SectionSiteSettings([
                'siteId' => $site->id,
                'enabledByDefault' => true,
            ]),
        ],
    ]);

    $section->setEntryTypes([$entryType]);
    Sections::saveSection($section);

    $author = User::find()->one();

    if (!$author instanceof User) {
        $author = new User();
        $author->username = 'dryauthor';
        $author->email = 'dryauthor@example.com';
        Elements::saveElement($author);
    }

    return ['section' => $section, 'entryType' => $entryType, 'author' => $author];
}

it('executes createEntry and updateEntry without writing to Craft in dry-run mode', function (): void {
    ['section' => $section, 'entryType' => $entryType, 'author' => $author] = setup_dry_run_content();

    $existing = new Entry();
    $existing->sectionId = $section->id;
    $existing->typeId = $entryType->id;
    $existing->title = 'Original';
    $existing->setAuthorId($author->id);
    Elements::saveElement($existing);

    $beforeCount = Entry::find()->status(null)->drafts(null)->count();

    $pipeline = Pipeline::query()->create([
        'name' => 'Dry run writes',
        'enabled' => true,
        'steps' => [
            [
                'handle' => 'build_title',
                'type' => 'transform',
                'settings' => ['value' => 'Draft: {{ manual.data.entry.title }}'],
            ],
            [
                'handle' => 'make_copy',
                'type' => 'createEntry',
                'settings' => [
                    'section' => 'dryBlog',
                    'title' => '{{ build_title.data.value }}',
                    'authorId' => $author->id,
                ],
            ],
            [
                'handle' => 'edit_source',
                'type' => 'updateEntry',
                'settings' => [
                    'title' => 'Updated {{ manual.data.entry.title }}',
                    'publish' => true,
                ],
            ],
        ],
    ]);

    $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $run = app(Runner::class)->dryRun($trigger, $existing->id);
    $steps = $run->steps()->orderBy('position')->get();

    $existingReloaded = Entry::find()->id($existing->id)->status(null)->one();

    expect($run->error)
        ->toBeNull()
        ->and($run->dryRun)
        ->toBeTrue()
        ->and($run->status)
        ->toBe(RunStatus::Succeeded)
        ->and(Entry::find()->status(null)->drafts(null)->count())
        ->toBe($beforeCount)
        ->and($existingReloaded->title)
        ->toBe('Original')
        ->and($steps)
        ->toHaveCount(3)
        ->and($steps[0]->position)
        ->toBe(0)
        ->and($steps[0]->status)
        ->toBe('succeeded')
        ->and($steps[0]->durationMs)
        ->toBeGreaterThanOrEqual(0)
        ->and($steps[1]->output)
        ->toMatchArray([
            'entryId' => null,
            'draftId' => null,
            'dryRun' => true,
            'action' => 'draft',
            'section' => 'dryBlog',
            'entryType' => 'dryArticle',
            'title' => 'Draft: Original',
        ])
        ->and($steps[2]->output)
        ->toMatchArray([
            'entryId' => $existing->id,
            'draftId' => null,
            'dryRun' => true,
            'action' => 'publish',
            'title' => 'Updated Original',
        ]);
});

it('does not trip the circuit breaker or run cap on dry runs', function (): void {
    $settings = Settings::current();
    $originalMaxFailures = $settings->maxFailures;
    $originalRunsPerHour = $settings->runsPerHour;
    $settings->maxFailures = 1;
    $settings->runsPerHour = 1;

    try {
        $pipeline = Pipeline::query()->create([
            'name' => 'Broken dry run',
            'enabled' => true,
            'steps' => [
                ['handle' => 'bad', 'type' => 'continueIf', 'settings' => ['expression' => '']],
            ],
        ]);

        $trigger = $pipeline->triggers()->create(['type' => TriggerType::Manual]);

        $run = app(Runner::class)->dryRun($trigger);
        $pipeline->refresh();

        expect($run->status)
            ->toBe(RunStatus::Failed)
            ->and($run->dryRun)
            ->toBeTrue()
            ->and($run->steps()->first()->status)
            ->toBe('failed')
            ->and($pipeline->pausedAt)
            ->toBeNull()
            ->and(app(LoopGuard::class)->allow($trigger))
            ->toBeTrue();
    } finally {
        $settings->maxFailures = $originalMaxFailures;
        $settings->runsPerHour = $originalRunsPerHour;
    }
});

it('returns dry-run results as JSON from DryRunController and handles missing resources', function (): void {
    $pipeline = Pipeline::query()->create([
        'name' => 'JSON dry run',
        'enabled' => true,
        'steps' => [
            ['handle' => 'hello', 'type' => 'transform', 'settings' => ['value' => 'hi {{ manual.type }}']],
        ],
    ]);

    $pipeline->triggers()->create(['type' => TriggerType::Manual]);

    $request = Request::create('/pipeline/' . $pipeline->id . '/dry-run', 'POST', []);
    $response = app(DryRunController::class)($request, app(Pipelines::class), app(Runner::class), $pipeline->id);
    $data = $response->getData(true);

    expect($response->getStatusCode())
        ->toBe(200)
        ->and($data['dryRun'])
        ->toBeTrue()
        ->and($data['status'])
        ->toBe('succeeded')
        ->and($data['steps'])
        ->toHaveCount(1)
        ->and($data['steps'][0]['handle'])
        ->toBe('hello')
        ->and($data['steps'][0]['output'])
        ->toBe(['value' => 'hi manual']);

    expect(static fn() => app(DryRunController::class)(
        $request,
        app(Pipelines::class),
        app(Runner::class),
        id: 999_999,
    ))
        ->toThrow(NotFoundHttpException::class);

    $triggerless = Pipeline::query()->create(['name' => 'No trigger', 'enabled' => true, 'steps' => []]);
    expect(static fn() => app(DryRunController::class)(
        $request,
        app(Pipelines::class),
        app(Runner::class),
        $triggerless->id,
    ))->toThrow(static function (HttpException $exception): void {
        expect($exception->getStatusCode())->toBe(422);
    });
});
