<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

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
        private readonly Sections $sections,
        private readonly EntryTypes $entryTypes,
        private readonly Sites $sites,
    ) {}

    public function __invoke(?int $id = null): Response
    {
        return Inertia::render('pipeline/Edit', [
            'title' => $id === null ? 'New pipeline' : 'Edit pipeline',
            'id' => $id,
            'indexUrl' => Url::cpUrl('pipeline'),
            'sections' => $this->options($this->sections->getAllSections()),
            'entryTypes' => $this->options($this->entryTypes->getAllEntryTypes()),
            'sites' => $this->options($this->sites->getAllSites()),
        ]);
    }

    /**
     * @param Collection<int, Section|EntryType|Site> $items
     * @return list<array{id: int|null, name: string|null, handle: string|null}>
     */
    private function options(Collection $items): array
    {
        return $items
            ->map(static fn(Section|EntryType|Site $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'handle' => $item->handle,
            ])
            ->values()
            ->all();
    }
}
