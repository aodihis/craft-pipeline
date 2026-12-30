<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Enums\TriggerType;
use aodihis\craftpipeline\Models\Pipeline;
use aodihis\craftpipeline\Models\Trigger;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Triggers;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Enums\CreateActionPosition;
use CraftCms\Cms\Ui\Nodes\Table as UiTable;
use CraftCms\Cms\Ui\Nodes\TemplateContent;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\View\TemplateMode;

use function CraftCms\Cms\template;

/**
 * Renders the pipelines index table.
 */
final class IndexController
{
    public function __construct(
        private readonly Triggers $triggers,
    ) {}

    public function __invoke(Pipelines $pipelines): CpScreenResponse
    {
        $triggers = $this->triggers;

        $rows = $pipelines->all()->map(static function (Pipeline $pipeline) use ($triggers): array {
            $url = Url::cpUrl('pipeline/' . $pipeline->id);

            return [
                'id' => $pipeline->id,
                'name' => ['label' => $pipeline->name, 'url' => $url],
                'trigger' => $pipeline
                    ->triggers
                    ->map(static fn(Trigger $trigger): string => $triggers->label($trigger->type))
                    ->implode(', '),
                'status' => ['html' => self::statusBadge($pipeline)],
                'lastRun' => $pipeline->latestRun !== null
                    ? [
                        'html' => Html::tag('craft-badge', Html::encode($pipeline->latestRun->status->label()), [
                            'fill' => $pipeline->latestRun->status->badgeFill(),
                        ]),
                    ]
                    : null,
                'pause' => self::pauseButton($pipeline),
                'run' => self::runButton($pipeline),
                '_status' => $pipeline->pausedAt !== null ? 'warning' : $pipeline->enabled,
                '_deleteUrl' => $url,
                '_deleteConfirmMessage' => 'Are you sure you want to delete “' . $pipeline->name . '”?',
            ];
        });

        $table = UiTable::make('pipelines')
            ->columns([
                ['key' => 'name', 'label' => 'Name', 'sortable' => true],
                ['key' => 'trigger', 'label' => 'Trigger'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'lastRun', 'label' => 'Last Run'],
                ['key' => 'pause', 'label' => 'Pause', 'thin' => true, 'headerSrOnly' => true],
                ['key' => 'run', 'label' => 'Run', 'thin' => true, 'headerSrOnly' => true],
            ])
            ->rows($rows)
            ->searchable()
            ->emptyMessage('No pipelines yet.')
            ->createAction('New pipeline', Url::cpUrl('pipeline/new'))
            ->createActionPosition(CreateActionPosition::Header)
            ->deletable();

        $importHtml = template(
            'pipeline/pipelines/import',
            ['importUrl' => Url::cpUrl('pipeline/import')],
            templateMode: TemplateMode::Cp,
        );

        return new CpScreenResponse()
            ->title('Pipelines')
            ->selectedSubnavItem('pipelines')
            ->ui(Ui::make([
                $table,
                TemplateContent::make('pipeline-import', $importHtml)->trusted(),
            ]));
    }

    private static function statusBadge(Pipeline $pipeline): string
    {
        if ($pipeline->pausedAt !== null) {
            return Html::tag('craft-badge', 'Paused', [
                'fill' => 'warning',
                'title' => $pipeline->pausedReason,
            ]);
        }

        if ($pipeline->enabled) {
            return Html::tag('craft-badge', 'Enabled', ['fill' => 'success']);
        }

        return Html::tag('craft-badge', 'Disabled', ['fill' => 'gray']);
    }

    /** @return array{html: string}|null */
    private static function pauseButton(Pipeline $pipeline): ?array
    {
        $isPaused = $pipeline->pausedAt !== null;

        if (!$isPaused && !$pipeline->enabled) {
            return null;
        }

        $button = Html::tag('craft-button', $isPaused ? 'Resume' : 'Pause', [
            'type' => 'submit',
            'variant' => 'plain',
            'size' => 'small',
            'title' => $isPaused ? $pipeline->pausedReason ?? 'Resume pipeline' : 'Pause pipeline',
        ]);

        return [
            'html' => Html::tag('form', Html::csrfInput() . $button, [
                'method' => 'post',
                'action' => Url::cpUrl('pipeline/' . $pipeline->id . ($isPaused ? '/resume' : '/pause')),
            ]),
        ];
    }

    /** @return array{html: string}|null */
    private static function runButton(Pipeline $pipeline): ?array
    {
        $hasManual = $pipeline->triggers->contains(
            static fn(Trigger $trigger): bool => $trigger->type === TriggerType::Manual,
        );

        if (!$hasManual) {
            return null;
        }

        $canRun = $pipeline->enabled && $pipeline->pausedAt === null;

        $title = match (true) {
            $canRun => 'Run now',
            $pipeline->pausedAt !== null => $pipeline->pausedReason ?? 'Pipeline is paused',
            default => 'Enable pipeline to run',
        };

        $button = Html::tag(
            'craft-button',
            Html::tag('craft-icon', '', [
                'name' => 'play',
                'label' => 'Run ' . $pipeline->name,
            ]),
            [
                'type' => 'submit',
                'variant' => 'plain',
                'size' => 'small',
                'icon' => true,
                'disabled' => !$canRun,
                'title' => $title,
            ],
        );

        return [
            'html' => Html::tag('form', Html::csrfInput() . $button, [
                'method' => 'post',
                'action' => Url::cpUrl('pipeline/' . $pipeline->id . '/run'),
            ]),
        ];
    }
}
