<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Data\RunFilters;
use aodihis\craftpipeline\Data\RunFormatting;
use aodihis\craftpipeline\Enums\RunStatus;
use aodihis\craftpipeline\Models\Run;
use aodihis\craftpipeline\Services\Pipelines;
use aodihis\craftpipeline\Services\Runs;
use CraftCms\Cms\Cp\Enums\TableAppearance;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Arr;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Nodes\Table as UiTable;
use CraftCms\Cms\Ui\Nodes\TemplateContent;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

use function CraftCms\Cms\template;

/**
 * Renders the filterable run log as a Craft admin table.
 */
final class RunsController
{
    public function __invoke(Request $request, Runs $runs, Pipelines $pipelines): CpScreenResponse
    {
        $filters = RunFilters::fromRequest($request);
        $paginator = $runs->filter($filters, RunFilters::perPageFromRequest($request));

        $filtersHtml = template(
            'pipeline/runs/filters',
            [
                'pipelines' => $pipelines->all(),
                'filters' => $filters->toViewArray(),
                'hasFilters' => $filters->hasBarFilters(),
                'indexUrl' => Url::cpUrl('pipeline/runs'),
            ],
            templateMode: TemplateMode::Cp,
        );

        return new CpScreenResponse()
            ->title('Runs')
            ->selectedSubnavItem('runs')
            ->ui(Ui::make([
                TemplateContent::make('run-filters', $filtersHtml)->trusted(),
                self::buildTable($paginator, $filters),
            ]));
    }

    /** @param LengthAwarePaginator<int, Run> $paginator */
    private static function buildTable(LengthAwarePaginator $paginator, RunFilters $filters): UiTable
    {
        $rows = array_map(self::formatRow(...), $paginator->items());

        return UiTable::make('runs')
            ->columns([
                ['key' => 'run', 'label' => 'Run', 'thin' => true],
                ['key' => 'pipeline', 'label' => 'Pipeline'],
                ['key' => 'trigger', 'label' => 'Trigger'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'steps', 'label' => 'Steps', 'thin' => true],
                ['key' => 'started', 'label' => 'Started'],
                ['key' => 'duration', 'label' => 'Duration', 'thin' => true],
            ])
            ->rows($rows)
            ->perPage($paginator->perPage(), RunFilters::PER_PAGE_OPTIONS)
            ->pagination(Arr::only($paginator->toArray(), [
                'total',
                'per_page',
                'current_page',
                'last_page',
                'next_page_url',
                'prev_page_url',
                'from',
                'to',
            ]))
            ->searchable('Search runs…')
            ->statusFilter(array_map(static fn(RunStatus $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'fill' => $case->badgeFill(),
            ], RunStatus::cases()))
            ->appearance(TableAppearance::Flush)
            ->emptyMessage($filters->hasAny() ? 'No runs match the current filters.' : 'No runs yet.');
    }

    /** @return array<string, mixed> */
    private static function formatRow(Run $run): array
    {
        $url = Url::cpUrl('pipeline/runs/' . $run->id);
        $pipelineName = $run->pipeline->name ?? '—';
        $started = $run->startedAt ?? $run->dateCreated;

        $pipelineHtml = Html::a(Html::encode($pipelineName), $url);

        if ($run->dryRun) {
            $pipelineHtml .= ' ' . Html::tag('craft-badge', 'Dry run', ['fill' => 'gray']);
        }

        return [
            'id' => $run->id,
            'run' => ['label' => '#' . $run->id, 'url' => $url],
            'pipeline' => ['html' => $pipelineHtml],
            'trigger' => $run->trigger?->type->label() ?? '—',
            'status' => [
                'html' => Html::tag('craft-badge', Html::encode($run->status->label()), [
                    'fill' => $run->status->badgeFill(),
                ]),
            ],
            'steps' => (int) ($run->steps_count ?? 0),
            'started' => $started !== null ? ['date' => $started->toIso8601String()] : '—',
            'duration' => RunFormatting::duration($run) ?? '—',
            '_status' => $run->status->value,
        ];
    }
}
