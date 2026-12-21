<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Tests\Support;

use aodihis\craftpipeline\Contracts\Step;
use aodihis\craftpipeline\Data\RunContext;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Elements;

/**
 * Updates the trigger entry or creates a new entry during a run.
 */
final class SaveEntryStep implements Step
{
    public static function type(): string
    {
        return 'saveEntry';
    }

    public static function label(): string
    {
        return 'Save entry';
    }

    public function run(RunContext $context, array $settings): array
    {
        if (($settings['mode'] ?? 'update') === 'create') {
            $entry = new Entry();
            $entry->sectionId = (int) $settings['sectionId'];
            $entry->typeId = (int) $settings['typeId'];
            $entry->title = (string) ($settings['title'] ?? 'Created by step');
            Elements::saveElement($entry);

            return ['entryId' => $entry->id];
        }

        $entry = Entry::find()->id($context->entryId)->status(null)->one();

        if ($entry instanceof Entry) {
            $entry->title = (string) ($settings['title'] ?? 'Updated by step');
            Elements::saveElement($entry);
        }

        return ['entryId' => $context->entryId];
    }
}
