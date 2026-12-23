<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Ui\Controls\Number;
use CraftCms\Cms\Ui\Enums\ControlMode;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;

/**
 * Renders the plugin settings.
 */
final class SettingsController
{
    public function __invoke(): CpScreenResponse
    {
        $ui = Ui::make([
            Field::make('Maximum chain depth', Number::make('maxDepth')->min(1))->instructions(
                'Stops a pipeline that triggers itself.',
            ),
            Field::make('Runs per pipeline per hour', Number::make('runsPerHour')->min(1)),
            Field::make('Agent tokens per pipeline per day', Number::make('tokensPerDay')->min(1)),
            Field::make('Keep runs for (days)', Number::make('pruneDays')->min(1)),
        ]);

        $context = new UiContext(values: [
            'maxDepth' => 3,
            'runsPerHour' => 60,
            'tokensPerDay' => 100_000,
            'pruneDays' => 30,
        ], mode: ControlMode::ReadOnly);

        return new CpScreenResponse()
            ->title('Settings')
            ->selectedSubnavItem('settings')
            ->ui($ui, $context, props: ['readOnly' => true]);
    }
}
