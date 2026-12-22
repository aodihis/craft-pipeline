<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Pipelines;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\EntryTypes;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Sections;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Site\Sites;
use CraftCms\Cms\Support\Url;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the editor for a new pipeline, or an existing one by ID.
 */
final class EditController
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Sections $sections,
        private readonly EntryTypes $entryTypes,
        private readonly Sites $sites,
    ) {}

    public function __invoke(?int $id = null): Response
    {
        $pipeline = $id !== null ? $this->pipelines->find($id) : null;

        if ($id !== null && $pipeline === null) {
            abort(404);
        }

        return Inertia::render('pipeline/Edit', [
            'title' => $pipeline === null ? 'New pipeline' : $pipeline->name,
            'id' => $pipeline?->id,
            'indexUrl' => Url::cpUrl('pipeline'),
            'saveUrl' => $pipeline === null ? Url::cpUrl('pipeline') : Url::cpUrl('pipeline/' . $pipeline->id),
            'deleteUrl' => $pipeline === null ? null : Url::cpUrl('pipeline/' . $pipeline->id),
            'dryRunUrl' => $pipeline === null ? null : Url::cpUrl('pipeline/' . $pipeline->id . '/dry-run'),
            'pipeline' => $pipeline === null
                ? null
                : [
                    'id' => $pipeline->id,
                    'name' => $pipeline->name,
                    'enabled' => $pipeline->enabled,
                    'pausedAt' => $pipeline->pausedAt?->toIso8601String(),
                    'pausedReason' => $pipeline->pausedReason,
                    'triggers' => $pipeline
                        ->triggers
                        ->map(static fn(Trigger $trigger): array => [
                            'id' => $trigger->id,
                            'type' => $trigger->type->value,
                            'settings' => $trigger->settings ?? [],
                        ])
                        ->values()
                        ->all(),
                    'steps' => $pipeline->steps,
                ],
            'sections' => $this->sectionOptions(),
            'entryTypes' => $this->options($this->entryTypes->getAllEntryTypes()),
            'sites' => $this->options($this->sites->getAllSites()),
        ]);
    }

    /**
     * @return list<array{id: int|null, name: string|null, handle: string|null, entryTypeIds: list<int>}>
     */
    private function sectionOptions(): array
    {
        return $this->sections
            ->getAllSections()
            ->map(fn(Section $section): array => [
                'id' => $section->id,
                'name' => $section->name,
                'handle' => $section->handle,
                'entryTypeIds' => $this->sectionEntryTypeIds($section),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private function sectionEntryTypeIds(Section $section): array
    {
        $ids = [];

        foreach ($section->getEntryTypes() as $type) {
            if ($type->id === null) {
                continue;
            }

            $ids[] = $type->id;
        }

        return $ids;
    }

    /**
     * @param Collection<int, EntryType|Site> $items
     * @return list<array{id: int|null, name: string|null, handle: string|null}>
     */
    private function options(Collection $items): array
    {
        return $items
            ->map(static fn(EntryType|Site $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'handle' => $item->handle,
            ])
            ->values()
            ->all();
    }
}
