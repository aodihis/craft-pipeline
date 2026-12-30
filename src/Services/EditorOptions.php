<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Services;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use CraftCms\Cms\Asset\Data\Volume;
use CraftCms\Cms\Asset\Volumes;
use CraftCms\Cms\Cp\SelectOptions;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\EntryTypes;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Sections;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Site\Sites;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Container\Attributes\Scoped;

/**
 * Loads Craft sections, entry types, sites, volumes, users and fields for the editor.
 */
#[Scoped]
final class EditorOptions
{
    public function __construct(
        private readonly Sections $sections,
        private readonly EntryTypes $entryTypes,
        private readonly Sites $sites,
        private readonly Volumes $volumes,
        private readonly FieldSchema $fieldSchema,
    ) {}

    /**
     * @return list<array{id: int|null, name: string|null, handle: string|null, type: string, entryTypeIds: list<int>}>
     */
    public function sections(): array
    {
        return $this->sections
            ->getAllSections()
            ->map(static fn(Section $section): array => [
                'id' => $section->id,
                'name' => $section->name,
                'handle' => $section->handle,
                'type' => $section->type->value,
                'entryTypeIds' => collect($section->getEntryTypes())
                    ->pluck('id')
                    ->filter(static fn(mixed $id): bool => is_int($id))
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *     id: int|null,
     *     name: string|null,
     *     handle: string|null,
     *     hasTitleField: bool,
     *     fields: list<array<string, mixed>>,
     * }>
     */
    public function entryTypes(): array
    {
        return $this->entryTypes
            ->getAllEntryTypes()
            ->map(fn(EntryType $entryType): array => [
                'id' => $entryType->id,
                'name' => $entryType->name,
                'handle' => $entryType->handle,
                'hasTitleField' => $entryType->hasTitleField,
                'fields' => $this->fieldSchema->forEntryType($entryType),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int|null, name: string|null, handle: string|null}>
     */
    public function sites(): array
    {
        return $this->sites
            ->getAllSites()
            ->map(static fn(Site $site): array => [
                'id' => $site->id,
                'name' => $site->name,
                'handle' => $site->handle,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int|null, name: string|null, handle: string|null}>
     */
    public function volumes(): array
    {
        return $this->volumes
            ->getAllVolumes()
            ->map(static fn(Volume $volume): array => [
                'id' => $volume->id,
                'name' => $volume->name,
                'handle' => $volume->handle,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, name: string, handle: string}>
     */
    public function authors(): array
    {
        $authors = [];

        foreach (User::find()->can('accessCp')->limit(200)->all() as $user) {
            if ($user->id === null) {
                continue;
            }

            $authors[] = [
                'id' => $user->id,
                'name' => $user->getName(),
                'handle' => $user->username ?? $user->email ?? (string) $user->id,
            ];
        }

        return $authors;
    }

    /**
     * @return list<array{id: int, name: string, handle: string}>
     */
    public function userGroups(): array
    {
        if (!Edition::isAtLeast(Edition::Pro)) {
            return [];
        }

        $groups = [];

        foreach (UserGroups::getAllGroups() as $group) {
            if ($group->id === null) {
                continue;
            }

            $groups[] = [
                'id' => (int) $group->id,
                'name' => (string) $group->name,
                'handle' => (string) $group->handle,
            ];
        }

        return $groups;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function userFields(): array
    {
        return $this->fieldSchema->forUser();
    }

    /**
     * @return list<array{
     *     id: int,
     *     uid: string,
     *     name: string,
     *     enabled: bool,
     *     manualTriggers: list<string>,
     * }>
     */
    public function pipelines(): array
    {
        return Pipeline::query()
            ->with('triggers:id,pipelineId,handle,type')
            ->orderBy('name')
            ->get()
            ->map(static fn(Pipeline $pipeline): array => [
                'id' => (int) $pipeline->id,
                'uid' => (string) $pipeline->uid,
                'name' => $pipeline->name,
                'enabled' => (bool) $pipeline->enabled,
                'manualTriggers' => $pipeline
                    ->triggers
                    ->filter(static fn(Trigger $trigger): bool => $trigger->type === TriggerType::Manual)
                    ->map(static fn(Trigger $trigger): string => $trigger->handle)
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Returns Craft's redacted environment variable suggestions for secret and config fields.
     *
     * @return list<array{name: string, hint: string}>
     */
    public function envVars(): array
    {
        $groups = SelectOptions::getEnvSuggestions();
        $options = $groups[0]['options'] ?? [];

        return array_map(static fn(array $option): array => [
            'name' => (string) $option['value'],
            'hint' => is_scalar($option['data']['hint'] ?? null) ? (string) $option['data']['hint'] : '',
        ], $options);
    }
}
